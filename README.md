# PDF para Áudio — Leitor Natural Gratuito 🎧

Um sistema web completo que extrai textos de documentos PDF e os converte em áudio (MP3) de altíssima qualidade utilizando **Vozes Neurais da Microsoft (Edge TTS)**. Uma solução 100% gratuita, oferecendo uma experiência de escuta extremamente realista e natural.

---

## ✨ Principais Funcionalidades

- **Vozes Humanizadas (Neural TTS):** Maior fidelidade vocal do mercado com a tecnologia Microsoft Edge TTS, oferecendo mais de 15 vozes em Português do Brasil (pt-BR) disponíveis, tanto femininas (Francisca, Brenda, etc.) quanto masculinas (Antonio, Donato, etc.).
- **Processamento Assíncrono com Chunks Inteligentes:** Não importa se o PDF tem 2 ou 200 páginas, o sistema processa grandes volumes dividindo o texto em blocos de até 4000 caracteres nos bastidores. O navegador não trava.
- **Acompanhamento em Tempo Real:** Uma elegante interface informa o andamento com uma barra de progresso dinâmica enquanto o servidor atua em Background (*polling* via AJAX).
- **Personalização Total:** Permite selecionar o leitor (voz) e ajustar a velocidade de fala ao seu gosto antes de converter.
- **Streaming e Download:** Reprodutor de áudio nativo integrado no fim do processo para ouvir ali mesmo, ou basta clicar em "Baixar MP3" para ouvir offline onde e quando quiser.
- **Acessibilidade:** Perfeito para estudantes, concurseiros, e qualquer pessoa que deseja ler documentos grandes enquanto realiza outras atividades.

## 🛠 Tecnologias Utilizadas

A arquitetura moderna foi pensada para resolver desafios com arquivos pesados de forma elegante:

- **Frontend:** HTML5, CSS3, e Vanilla JS (Interfaces ricas, partículas em CSS, Drag-and-Drop, requisições AJAX assíncronas).
- **Backend:** PHP 8+. É aqui que o PDF é recebido, parseado e que as conversões são preparadas e roteadas (`process.php`).
- **Extração de Texto:** Biblioteca `smalot/pdfparser`.
- **Motor de Voz (TTS Engine):** Python (`tts_engine.py`) utilizando a biblioteca `edge-tts`. É disparado ativamente pelo PHP, processando textos pesados e unindo o áudio gerado.

---

## 🚀 Como Executar Localmente

Siga estas instruções para replicar o projeto no seu ambiente:

### Pré-requisitos
- Servidor Web com **PHP 8+** (Ex: XAMPP, WAMP, Laragon)
- [Composer](https://getcomposer.org/) instaldado.
- [Python 3.7+](https://www.python.org/) adicionado ao PATH do sistema.

### Passo a Passo

1. **Clone o Repositório:**
   ```bash
   git clone https://github.com/SEU_USUARIO/NOME_DO_SEU_REPOSITORIO.git
   cd NOME_DO_SEU_REPOSITORIO
   ```

2. **Instale as Dependências do PHP:**
   ```bash
   composer install
   ```

3. **Instale a Dependência do Python:**
   ```bash
   pip install edge-tts
   ```

4. **Rodando a Aplicação:**
   Mova o projeto para o diretório local do servidor (ex: `htdocs` no XAMPP). Acesse no seu navegador: `http://localhost/nome-da-pasta`

---

## 📄 Licença

Este projeto é desenvolvido para fins educacionais e uso pessoal. O uso da tecnologia base (*Edge TTS*) é regido pelas regras e diretrizes da Microsoft sobre acessibilidade e voz neural comercial não listada.
