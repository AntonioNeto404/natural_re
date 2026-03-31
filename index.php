<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>PDF para Áudio — Leitor Natural Gratuito</title>
    <meta name="description" content="Converta documentos PDF em áudio com voz natural humana. 100% gratuito, sem cadastro.">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/style.css">
</head>
<body>
    <!-- Partículas de fundo animadas -->
    <div class="bg-particles">
        <div class="particle"></div>
        <div class="particle"></div>
        <div class="particle"></div>
        <div class="particle"></div>
        <div class="particle"></div>
        <div class="particle"></div>
    </div>

    <div class="container">
        <!-- Header -->
        <header class="header">
            <div class="logo">
                <div class="logo-icon">
                    <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M12 1a3 3 0 0 0-3 3v8a3 3 0 0 0 6 0V4a3 3 0 0 0-3-3z"/>
                        <path d="M19 10v2a7 7 0 0 1-14 0v-2"/>
                        <line x1="12" y1="19" x2="12" y2="23"/>
                        <line x1="8" y1="23" x2="16" y2="23"/>
                    </svg>
                </div>
                <div>
                    <h1>NaturalReader</h1>
                    <span class="badge">100% Gratuito</span>
                </div>
            </div>
            <p class="subtitle">Transforme seus PDFs em áudio com <strong>vozes neurais</strong> incrivelmente naturais</p>
        </header>

        <!-- Card principal -->
        <main class="main-card">
            <!-- Zona de Upload -->
            <div class="upload-zone" id="uploadZone">
                <div class="upload-icon">
                    <svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
                        <polyline points="14 2 14 8 20 8"/>
                        <line x1="12" y1="18" x2="12" y2="12"/>
                        <polyline points="9 15 12 12 15 15"/>
                    </svg>
                </div>
                <h3>Arraste seu PDF aqui</h3>
                <p>ou clique para selecionar</p>
                <input type="file" id="fileInput" accept=".pdf" hidden>
            </div>

            <!-- Info do arquivo selecionado -->
            <div class="file-info" id="fileInfo" style="display:none;">
                <div class="file-icon">
                    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
                        <polyline points="14 2 14 8 20 8"/>
                    </svg>
                </div>
                <div class="file-details">
                    <span class="file-name" id="fileName"></span>
                    <span class="file-size" id="fileSize"></span>
                </div>
                <button class="btn-remove" id="btnRemove" title="Remover arquivo">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/>
                    </svg>
                </button>
            </div>

            <!-- Configurações -->
            <div class="settings" id="settings" style="display:none;">
                <div class="setting-group">
                    <label for="voiceSelect">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 1a3 3 0 0 0-3 3v8a3 3 0 0 0 6 0V4a3 3 0 0 0-3-3z"/><path d="M19 10v2a7 7 0 0 1-14 0v-2"/></svg>
                        Voz
                    </label>
                    <select id="voiceSelect">
                        <optgroup label="👩 Vozes Femininas">
                            <option value="pt-BR-FranciscaNeural" selected>Francisca (Recomendada)</option>
                            <option value="pt-BR-BrendaNeural">Brenda</option>
                            <option value="pt-BR-ElzaNeural">Elza</option>
                            <option value="pt-BR-GiovannaNeural">Giovanna</option>
                            <option value="pt-BR-LeilaNeural">Leila</option>
                            <option value="pt-BR-LeticiaNeural">Letícia</option>
                            <option value="pt-BR-ManuelaNeural">Manuela</option>
                            <option value="pt-BR-ThalitaNeural">Thalita</option>
                            <option value="pt-BR-YaraNeural">Yara</option>
                        </optgroup>
                        <optgroup label="👨 Vozes Masculinas">
                            <option value="pt-BR-AntonioNeural">Antonio</option>
                            <option value="pt-BR-DonatoNeural">Donato</option>
                            <option value="pt-BR-FabioNeural">Fábio</option>
                            <option value="pt-BR-HumbertoNeural">Humberto</option>
                            <option value="pt-BR-JulioNeural">Julio</option>
                            <option value="pt-BR-NicolauNeural">Nicolau</option>
                            <option value="pt-BR-ValerioNeural">Valério</option>
                        </optgroup>
                    </select>
                </div>

                <div class="setting-group">
                    <label for="rateSlider">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polygon points="11 5 6 9 2 9 2 15 6 15 11 19 11 5"/><path d="M19.07 4.93a10 10 0 0 1 0 14.14"/><path d="M15.54 8.46a5 5 0 0 1 0 7.07"/></svg>
                        Velocidade: <span id="rateValue">Normal</span>
                    </label>
                    <input type="range" id="rateSlider" min="-50" max="50" value="0" step="10">
                </div>

                <button class="btn-convert" id="btnConvert">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <polygon points="5 3 19 12 5 21 5 3"/>
                    </svg>
                    Converter para Áudio
                </button>
            </div>

            <!-- Estado de Loading -->
            <div class="loading-state" id="loadingState" style="display:none;">
                <div class="loading-animation">
                    <div class="sound-wave">
                        <span></span><span></span><span></span><span></span><span></span>
                        <span></span><span></span><span></span><span></span>
                    </div>
                </div>
                <h3>Convertendo seu PDF...</h3>
                <p class="loading-text" id="loadingText">Enviando PDF para o servidor...</p>
                <div class="progress-container">
                    <div class="progress-bar">
                        <div class="progress-fill" id="progressFill"></div>
                    </div>
                    <span class="progress-percent" id="progressPercent">0%</span>
                </div>
            </div>

            <!-- Resultado -->
            <div class="result-state" id="resultState" style="display:none;">
                <div class="result-header">
                    <div class="success-icon">
                        <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/>
                            <polyline points="22 4 12 14.01 9 11.01"/>
                        </svg>
                    </div>
                    <h3>Áudio gerado com sucesso!</h3>
                </div>

                <div class="audio-player-container">
                    <audio id="audioPlayer" controls></audio>
                </div>

                <div class="result-info" id="resultInfo"></div>

                <div class="result-actions">
                    <a class="btn-download" id="btnDownload" download>
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/>
                            <polyline points="7 10 12 15 17 10"/>
                            <line x1="12" y1="15" x2="12" y2="3"/>
                        </svg>
                        Baixar MP3
                    </a>
                    <button class="btn-new" id="btnNew">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <polyline points="1 4 1 10 7 10"/>
                            <path d="M3.51 15a9 9 0 1 0 2.13-9.36L1 10"/>
                        </svg>
                        Novo PDF
                    </button>
                </div>
            </div>

            <!-- Estado de Erro -->
            <div class="error-state" id="errorState" style="display:none;">
                <div class="error-icon">
                    <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <circle cx="12" cy="12" r="10"/>
                        <line x1="15" y1="9" x2="9" y2="15"/>
                        <line x1="9" y1="9" x2="15" y2="15"/>
                    </svg>
                </div>
                <h3>Ops, algo deu errado</h3>
                <p class="error-message" id="errorMessage"></p>
                <button class="btn-retry" id="btnRetry">Tentar Novamente</button>
            </div>
        </main>

        <!-- Footer -->
        <footer class="footer">
            <p>Powered by <strong>Microsoft Neural Voices</strong> via Edge TTS — Sem custo, sem limites</p>
        </footer>
    </div>

    <script src="assets/script.js"></script>
</body>
</html>
