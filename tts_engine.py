"""
Edge TTS Engine - Converte texto para áudio usando vozes neurais da Microsoft.
100% gratuito, sem API key necessária.

Melhorias v2:
- Chunk splitting inteligente por sentenças completas
- Pré-processamento final do texto para TTS
- Limpeza de artefatos e normalização de espaços
- Melhor feedback de progresso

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
import unicodedata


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


def preprocess_for_tts(text: str) -> str:
    """
    Pré-processamento final do texto antes de enviar ao Edge TTS.
    Foca em otimizar a leitura com pausas naturais e pronúncia correta.
    """
    # Normalizar Unicode NFC
    text = unicodedata.normalize('NFC', text)
    
    # Remover caracteres surrogates e de controle
    text = text.encode('utf-8', errors='ignore').decode('utf-8', errors='ignore')
    text = re.sub(r'[\ud800-\udfff]', '', text)
    text = re.sub(r'[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]', '', text)
    
    # Normalizar espaços
    text = re.sub(r'[ \t]+', ' ', text)
    
    # Substituir múltiplas quebras de linha por pausa (ponto + espaço)
    text = re.sub(r'\n\s*\n+', '. ', text)
    text = re.sub(r'\n', ' ', text)
    
    # Limpar pontuação duplicada resultante
    text = re.sub(r'\.{4,}', '...', text)
    text = re.sub(r'\.\s*\.(?!\.)', '.', text)
    text = re.sub(r',\s*\.', '.', text)
    text = re.sub(r'\.\s*,', ',', text)
    
    # Garantir espaço depois de pontuação
    text = re.sub(r'([.!?;:,])(?=[^\s.!?;:,\d\n"\'])', r'\1 ', text)
    
    # Limpar espaços múltiplos
    text = re.sub(r' {2,}', ' ', text)
    
    return text.strip()


def split_into_sentences(text: str) -> list:
    """
    Divide texto em sentenças completas, respeitando abreviações comuns.
    Retorna lista de sentenças.
    """
    # Abreviações comuns que terminam com ponto mas NÃO indicam fim de frase
    abbreviations = {
        'dr', 'dra', 'sr', 'sra', 'srta', 'prof', 'profa',
        'art', 'inc', 'fig', 'tab', 'ex', 'obs', 'ref', 'vol', 'ed',
        'jan', 'fev', 'mar', 'abr', 'mai', 'jun',
        'jul', 'ago', 'set', 'out', 'nov', 'dez',
        'av', 'rod', 'km', 'tel', 'dept', 'ltd', 'cia',
        'etc', 'vs', 'cf', 'eng', 'arq', 'adv',
        'cap', 'sec', 'par', 'num',
    }
    
    # Dividir por pontuação de fim de frase (. ! ? …) seguida de espaço
    # Usa uma abordagem simples: encontrar posições de corte
    sentences = []
    current = 0
    i = 0
    text_len = len(text)
    
    while i < text_len:
        ch = text[i]
        
        # Verifica se é pontuação de fim de frase
        if ch in '.!?…' and i + 1 < text_len and text[i + 1] in ' \t\n':
            # Verificar se a próxima palavra começa com maiúscula
            next_pos = i + 1
            while next_pos < text_len and text[next_pos] in ' \t\n':
                next_pos += 1
            
            if next_pos < text_len and text[next_pos].isupper():
                # Verificar se a palavra antes do ponto é uma abreviação
                # Encontrar início da palavra antes do ponto
                word_start = i - 1
                while word_start >= current and text[word_start].isalpha():
                    word_start -= 1
                word_start += 1
                
                word_before = text[word_start:i].lower()
                
                if word_before not in abbreviations:
                    # É fim de frase real — cortar aqui
                    sentence = text[current:i + 1].strip()
                    if sentence:
                        sentences.append(sentence)
                    current = next_pos
        i += 1
    
    # Último pedaço
    remaining = text[current:].strip()
    if remaining:
        sentences.append(remaining)
    
    return sentences if sentences else [text.strip()]


def create_smart_chunks(text: str, max_chars: int = 4000) -> list:
    """
    Divide texto em chunks respeitando limites de sentenças.
    Cada chunk termina em uma sentença completa (nunca corta uma frase no meio).
    """
    sentences = split_into_sentences(text)
    
    if not sentences:
        return [text] if text.strip() else []
    
    chunks = []
    current_chunk = ""
    
    for sentence in sentences:
        # Se a sentença sozinha excede o limite, dividir por vírgula/ponto-e-vírgula
        if len(sentence) > max_chars:
            if current_chunk:
                chunks.append(current_chunk.strip())
                current_chunk = ""
            
            # Dividir sentença longa por vírgulas ou ponto-e-vírgula
            sub_parts = re.split(r'([,;])\s+', sentence)
            sub_chunk = ""
            j = 0
            while j < len(sub_parts):
                part = sub_parts[j]
                if j + 1 < len(sub_parts) and re.match(r'^[,;]$', sub_parts[j + 1]):
                    part += sub_parts[j + 1]
                    j += 2
                else:
                    j += 1
                
                if len(sub_chunk) + len(part) + 1 > max_chars:
                    if sub_chunk:
                        chunks.append(sub_chunk.strip())
                    sub_chunk = part
                else:
                    sub_chunk += " " + part if sub_chunk else part
            
            if sub_chunk:
                # Adicionar ao próximo chunk ou criar novo
                if len(sub_chunk) > max_chars:
                    # Forçar corte por espaço (último recurso)
                    while len(sub_chunk) > max_chars:
                        split_pos = sub_chunk.rfind(' ', 0, max_chars)
                        if split_pos == -1:
                            split_pos = max_chars
                        chunks.append(sub_chunk[:split_pos].strip())
                        sub_chunk = sub_chunk[split_pos:].strip()
                if sub_chunk:
                    current_chunk = sub_chunk
            continue
        
        # Verificar se adicionar essa sentença excede o limite
        test = current_chunk + " " + sentence if current_chunk else sentence
        
        if len(test) > max_chars:
            # Salvar chunk atual e começar novo
            if current_chunk:
                chunks.append(current_chunk.strip())
            current_chunk = sentence
        else:
            current_chunk = test
    
    # Último chunk
    if current_chunk.strip():
        chunks.append(current_chunk.strip())
    
    # Garantir que cada chunk termina com pontuação
    for i in range(len(chunks)):
        chunk = chunks[i].strip()
        if chunk and not re.search(r'[.!?…]$', chunk):
            chunk += '.'
        chunks[i] = chunk
    
    return [c for c in chunks if c.strip()]


async def generate_audio(text: str, voice: str, output_file: str, rate: str = "+0%", pitch: str = "+0Hz", progress_file: str = None):
    """Gera áudio a partir do texto usando Edge TTS com chunks inteligentes."""
    
    # Pré-processamento final para TTS
    text = preprocess_for_tts(text)
    
    if not text:
        print("ERRO: Texto ficou vazio após pré-processamento.", file=sys.stderr)
        sys.exit(1)
    
    # Dividir em chunks inteligentes (por sentenças)
    chunks = create_smart_chunks(text, max_chars=4000)
    
    if not chunks:
        print("ERRO: Nenhum chunk gerado.", file=sys.stderr)
        sys.exit(1)
    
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
    
    rate_str = f"+{args.rate}%" if args.rate >= 0 else f"{args.rate}%"
    asyncio.run(generate_audio(text, args.voice, args.output, rate_str, args.pitch, args.progress))
    print("OK")


if __name__ == '__main__':
    main()
