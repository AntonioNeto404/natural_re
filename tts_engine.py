"""
Edge TTS Engine - Converte texto para áudio usando vozes neurais da Microsoft.
100% gratuito, sem API key necessária.

Uso: python tts_engine.py --voice VOICE_NAME --output OUTPUT_FILE [--progress PROGRESS_FILE]
O texto é lido via stdin.
"""
import asyncio
import sys
import argparse
import edge_tts
import os
import re
import json
import tempfile


def write_progress(progress_file, current, total, status="processing"):
    """Escreve progresso em arquivo JSON para o PHP ler."""
    if not progress_file:
        return
    try:
        data = {
            "current": current,
            "total": total,
            "percent": round((current / total) * 100) if total > 0 else 0,
            "status": status
        }
        # Escrever em arquivo temporário e renomear (atômico)
        tmp = progress_file + ".tmp"
        with open(tmp, 'w', encoding='utf-8') as f:
            json.dump(data, f)
        # No Windows, precisamos remover o destino antes de renomear
        if os.path.exists(progress_file):
            os.remove(progress_file)
        os.rename(tmp, progress_file)
    except Exception:
        pass


async def generate_audio(text: str, voice: str, output_file: str, rate: str = "+0%", pitch: str = "+0Hz", progress_file: str = None):
    """Gera áudio a partir do texto usando Edge TTS."""
    
    # Dividir em chunks para textos grandes
    max_chars = 4000
    chunks = []
    
    while len(text) > max_chars:
        split_pos = text.rfind('. ', 0, max_chars)
        if split_pos == -1:
            split_pos = text.rfind('\n', 0, max_chars)
        if split_pos == -1:
            split_pos = text.rfind(' ', 0, max_chars)
        if split_pos == -1:
            split_pos = max_chars
        
        chunks.append(text[:split_pos + 1].strip())
        text = text[split_pos + 1:].strip()
    
    if text.strip():
        chunks.append(text.strip())
    
    total_chunks = len(chunks)
    
    if total_chunks == 1:
        write_progress(progress_file, 0, 1, "processing")
        communicate = edge_tts.Communicate(chunks[0], voice, rate=rate, pitch=pitch)
        await communicate.save(output_file)
        write_progress(progress_file, 1, 1, "done")
    else:
        temp_files = []
        try:
            for i, chunk in enumerate(chunks):
                write_progress(progress_file, i, total_chunks, "processing")
                temp_path = os.path.join(tempfile.gettempdir(), f"tts_chunk_{os.getpid()}_{i}.mp3")
                communicate = edge_tts.Communicate(chunk, voice, rate=rate, pitch=pitch)
                await communicate.save(temp_path)
                temp_files.append(temp_path)
            
            write_progress(progress_file, total_chunks, total_chunks, "merging")
            
            # Concatenar os arquivos MP3
            with open(output_file, 'wb') as outfile:
                for temp_path in temp_files:
                    with open(temp_path, 'rb') as infile:
                        outfile.write(infile.read())
            
            write_progress(progress_file, total_chunks, total_chunks, "done")
        finally:
            for temp_path in temp_files:
                if os.path.exists(temp_path):
                    os.remove(temp_path)


def main():
    parser = argparse.ArgumentParser(description='Edge TTS - Texto para Áudio')
    parser.add_argument('--voice', type=str, default='pt-BR-FranciscaNeural',
                        help='Nome da voz (padrão: pt-BR-FranciscaNeural)')
    parser.add_argument('--output', type=str, required=True,
                        help='Caminho do arquivo de saída MP3')
    parser.add_argument('--rate', type=int, default=0,
                        help='Velocidade da fala em porcentagem (ex: 10, -10)')
    parser.add_argument('--pitch', type=str, default='+0Hz',
                        help='Tom da voz (ex: +5Hz, -5Hz)')
    parser.add_argument('--progress', type=str, default=None,
                        help='Caminho do arquivo de progresso JSON')
    parser.add_argument('--list-voices', action='store_true',
                        help='Listar vozes disponíveis em pt-BR')
    
    args = parser.parse_args()
    
    if args.list_voices:
        async def list_voices():
            voices = await edge_tts.list_voices()
            pt_voices = [v for v in voices if v['Locale'].startswith('pt-BR')]
            for v in pt_voices:
                print(f"{v['ShortName']}|{v['Gender']}|{v['FriendlyName']}")
        
        asyncio.run(list_voices())
        return
    
    # Ler texto do stdin
    text = sys.stdin.read().strip()
    
    if not text:
        print("ERRO: Nenhum texto recebido via stdin.", file=sys.stderr)
        sys.exit(1)
    
    # Limpar caracteres inválidos (surrogates, controle, etc.)
    text = text.encode('utf-8', errors='ignore').decode('utf-8', errors='ignore')
    text = re.sub(r'[\ud800-\udfff]', '', text)
    text = re.sub(r'[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]', '', text)
    text = text.strip()
    
    if not text:
        print("ERRO: Texto ficou vazio após limpeza.", file=sys.stderr)
        sys.exit(1)
    
    rate_str = f"+{args.rate}%" if args.rate >= 0 else f"{args.rate}%"
    asyncio.run(generate_audio(text, args.voice, args.output, rate_str, args.pitch, args.progress))
    print("OK")


if __name__ == '__main__':
    main()
