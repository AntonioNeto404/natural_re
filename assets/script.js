/**
 * NaturalReader — Script Principal
 * Upload AJAX, polling de progresso em tempo real, player de áudio
 */

document.addEventListener('DOMContentLoaded', () => {
    // ═══ Elementos ═══
    const uploadZone   = document.getElementById('uploadZone');
    const fileInput    = document.getElementById('fileInput');
    const fileInfo     = document.getElementById('fileInfo');
    const fileName     = document.getElementById('fileName');
    const fileSize     = document.getElementById('fileSize');
    const btnRemove    = document.getElementById('btnRemove');
    const settings     = document.getElementById('settings');
    const voiceSelect  = document.getElementById('voiceSelect');
    const rateSlider   = document.getElementById('rateSlider');
    const rateValue    = document.getElementById('rateValue');
    const btnConvert   = document.getElementById('btnConvert');
    const loadingState = document.getElementById('loadingState');
    const loadingText  = document.getElementById('loadingText');
    const progressFill = document.getElementById('progressFill');
    const progressPercent = document.getElementById('progressPercent');
    const resultState  = document.getElementById('resultState');
    const resultInfo   = document.getElementById('resultInfo');
    const audioPlayer  = document.getElementById('audioPlayer');
    const btnDownload  = document.getElementById('btnDownload');
    const btnNew       = document.getElementById('btnNew');
    const errorState   = document.getElementById('errorState');
    const errorMessage = document.getElementById('errorMessage');
    const btnRetry     = document.getElementById('btnRetry');

    let selectedFile = null;
    let pollInterval = null;

    // ═══ Upload Zone — Drag & Drop ═══
    uploadZone.addEventListener('click', () => fileInput.click());

    uploadZone.addEventListener('dragover', (e) => {
        e.preventDefault();
        uploadZone.classList.add('drag-over');
    });

    uploadZone.addEventListener('dragleave', () => {
        uploadZone.classList.remove('drag-over');
    });

    uploadZone.addEventListener('drop', (e) => {
        e.preventDefault();
        uploadZone.classList.remove('drag-over');
        const files = e.dataTransfer.files;
        if (files.length > 0) handleFile(files[0]);
    });

    fileInput.addEventListener('change', () => {
        if (fileInput.files.length > 0) handleFile(fileInput.files[0]);
    });

    // ═══ File Handling ═══
    function handleFile(file) {
        if (file.type !== 'application/pdf') {
            showError('Por favor, selecione um arquivo PDF válido.');
            return;
        }
        if (file.size > 50 * 1024 * 1024) {
            showError('O arquivo é muito grande. Limite: 50MB.');
            return;
        }

        selectedFile = file;
        fileName.textContent = file.name;
        fileSize.textContent = formatFileSize(file.size);

        uploadZone.style.display = 'none';
        fileInfo.style.display = 'flex';
        settings.style.display = 'block';
        errorState.style.display = 'none';
        resultState.style.display = 'none';
    }

    btnRemove.addEventListener('click', () => resetToUpload());

    // ═══ Rate Slider ═══
    rateSlider.addEventListener('input', () => {
        const val = parseInt(rateSlider.value);
        if (val === 0) rateValue.textContent = 'Normal';
        else if (val > 0) rateValue.textContent = `+${val}% mais rápido`;
        else rateValue.textContent = `${val}% mais lento`;
    });

    // ═══ Converter ═══
    btnConvert.addEventListener('click', () => {
        if (!selectedFile) return;
        startConversion();
    });

    async function startConversion() {
        showState('loading');
        setProgress(0, 'Enviando PDF para o servidor...');

        const formData = new FormData();
        formData.append('pdf', selectedFile);
        formData.append('voice', voiceSelect.value);

        const rateVal = parseInt(rateSlider.value);
        const rateStr = rateVal >= 0 ? `+${rateVal}%` : `${rateVal}%`;
        formData.append('rate', rateStr);

        try {
            const response = await fetch('process.php', {
                method: 'POST',
                body: formData
            });

            const result = await response.json();

            if (result.success) {
                // Iniciar polling de progresso
                const jobId = result.data.job_id;
                const totalChunks = result.data.estimated_chunks;
                setProgress(5, `Convertendo áudio... (0/${totalChunks} partes)`);
                startPolling(jobId, totalChunks);
            } else {
                showError(result.error || 'Erro desconhecido.');
            }
        } catch (err) {
            console.error('Erro:', err);
            showError('Erro de conexão com o servidor. Verifique se o XAMPP está rodando.');
        }
    }

    // ═══ Polling de Progresso ═══
    function startPolling(jobId, totalChunks) {
        let startTime = Date.now();

        pollInterval = setInterval(async () => {
            try {
                const response = await fetch(`status.php?job_id=${jobId}&_=${Date.now()}`);
                const result = await response.json();

                if (!result.success) {
                    stopPolling();
                    showError(result.error || 'Erro ao verificar status.');
                    return;
                }

                const data = result.data;
                const progress = data.progress;
                const elapsed = Math.floor((Date.now() - startTime) / 1000);
                const elapsedStr = formatTime(elapsed);

                if (data.error) {
                    stopPolling();
                    showError(data.error);
                    return;
                }

                if (data.finished) {
                    stopPolling();
                    setProgress(100, 'Concluído!');
                    setTimeout(() => showResult(data), 500);
                    return;
                }

                // Atualizar progresso
                const percent = Math.min(95, progress.percent || 0);
                const current = progress.current || 0;
                const total = progress.total || totalChunks;
                let statusText = '';

                switch (progress.status) {
                    case 'starting':
                        statusText = `Iniciando conversão... (${elapsedStr})`;
                        break;
                    case 'processing':
                        statusText = `Convertendo parte ${current + 1} de ${total}... (${elapsedStr})`;
                        break;
                    case 'merging':
                        statusText = `Mesclando áudio final... (${elapsedStr})`;
                        break;
                    default:
                        statusText = `Processando... (${elapsedStr})`;
                }

                setProgress(Math.max(5, percent), statusText);

            } catch (err) {
                // Ignorar erros de polling (rede) e tentar novamente
                console.warn('Polling error:', err);
            }
        }, 1500); // Polling a cada 1.5 segundos
    }

    function stopPolling() {
        if (pollInterval) {
            clearInterval(pollInterval);
            pollInterval = null;
        }
    }

    // ═══ Progress Bar ═══
    function setProgress(percent, text) {
        progressFill.style.animation = 'none';
        progressFill.style.width = percent + '%';
        progressFill.style.transition = 'width 0.8s ease';
        progressPercent.textContent = Math.round(percent) + '%';
        if (text) loadingText.textContent = text;
    }

    // ═══ Show Result ═══
    function showResult(data) {
        showState('result');

        audioPlayer.src = data.audio_url;
        btnDownload.href = data.audio_url;
        btnDownload.download = 'audio_' + Date.now() + '.mp3';

        const voiceName = data.voice ? data.voice.split('-').pop().replace('Neural', '') : '';
        resultInfo.innerHTML = `
            <span>📄 ${formatNumber(data.text_length)} caracteres</span>
            <span>💾 ${formatFileSize(data.file_size)}</span>
            ${voiceName ? `<span>🎙️ ${voiceName}</span>` : ''}
        `;
    }

    // ═══ Show Error ═══
    function showError(message) {
        stopPolling();
        showState('error');
        // Limitar tamanho da mensagem de erro
        if (message.length > 300) {
            message = message.substring(0, 300) + '...';
        }
        errorMessage.textContent = message;
    }

    // ═══ State Management ═══
    function showState(state) {
        uploadZone.style.display   = state === 'upload' ? 'block' : 'none';
        fileInfo.style.display     = (state === 'settings' || state === 'error') ? 'flex' : 'none';
        settings.style.display     = state === 'settings' ? 'block' : 'none';
        loadingState.style.display = state === 'loading' ? 'block' : 'none';
        resultState.style.display  = state === 'result' ? 'block' : 'none';
        errorState.style.display   = state === 'error' ? 'block' : 'none';
    }

    function resetToUpload() {
        stopPolling();
        selectedFile = null;
        fileInput.value = '';
        audioPlayer.src = '';
        progressFill.style.animation = '';
        progressFill.style.width = '0%';
        showState('upload');
        uploadZone.style.display = 'block';
    }

    // ═══ Extra Buttons ═══
    btnNew.addEventListener('click', resetToUpload);
    btnRetry.addEventListener('click', () => {
        if (selectedFile) {
            fileInfo.style.display = 'flex';
            settings.style.display = 'block';
            errorState.style.display = 'none';
        } else {
            resetToUpload();
        }
    });

    // ═══ Helpers ═══
    function formatFileSize(bytes) {
        if (bytes < 1024) return bytes + ' B';
        if (bytes < 1024 * 1024) return (bytes / 1024).toFixed(1) + ' KB';
        return (bytes / (1024 * 1024)).toFixed(1) + ' MB';
    }

    function formatNumber(num) {
        return new Intl.NumberFormat('pt-BR').format(num);
    }

    function formatTime(seconds) {
        if (seconds < 60) return `${seconds}s`;
        const min = Math.floor(seconds / 60);
        const sec = seconds % 60;
        return `${min}m ${sec}s`;
    }
});
