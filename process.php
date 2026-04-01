<?php
/**
 * process.php — Backend do conversor PDF para Áudio
 * 
 * Pipeline de extração e normalização de texto para TTS:
 * 1. Extrai texto do PDF (pdftotext Poppler OU smalot/pdfparser)
 * 2. Normaliza Unicode, corrige acentos, pontuação, hifenização
 * 3. Inicia conversão Edge TTS em background
 * 4. Retorna um job_id para polling de progresso
 */

require_once __DIR__ . '/vendor/autoload.php';

// Aumentar limites do PCRE para textos grandes de PDF (240k+)
ini_set('pcre.backtrack_limit', '5000000');  // 5M (default 1M)
ini_set('pcre.recursion_limit', '500000');   // 500k

use Smalot\PdfParser\Parser;

header('Content-Type: application/json; charset=utf-8');

// Configuração
$uploadDir = __DIR__ . '/uploads/';
$audioDir  = __DIR__ . '/audio/';
$pythonCmd = 'python';

// Garantir que os diretórios existem
if (!is_dir($uploadDir)) mkdir($uploadDir, 0777, true);
if (!is_dir($audioDir))  mkdir($audioDir, 0777, true);

function jsonResponse($success, $data = [], $error = '') {
    echo json_encode([
        'success' => $success,
        'data'    => $data,
        'error'   => $error
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// ═══════════════════════════════════════════════════════════════
// FUNÇÕES DE EXTRAÇÃO DE TEXTO
// ═══════════════════════════════════════════════════════════════

/**
 * Tenta extrair texto usando pdftotext (Poppler) — extração superior.
 * Retorna string com texto ou false se não disponível.
 */
function extractWithPdftotext(string $pdfPath): string|false {
    // Verificar se pdftotext está disponível
    $check = shell_exec('pdftotext -v 2>&1');
    if ($check === null || stripos($check, 'pdftotext') === false) {
        // Tentar caminhos comuns do Windows
        $paths = [
            'C:\\Program Files\\poppler\\Library\\bin\\pdftotext.exe',
            'C:\\ProgramData\\chocolatey\\bin\\pdftotext.exe',
            'C:\\poppler\\bin\\pdftotext.exe',
        ];
        $found = false;
        foreach ($paths as $path) {
            if (file_exists($path)) {
                $pdftotext = escapeshellarg($path);
                $found = true;
                break;
            }
        }
        if (!$found) {
            return false;
        }
    } else {
        $pdftotext = 'pdftotext';
    }

    $inputPath = escapeshellarg($pdfPath);
    $command = "$pdftotext -enc UTF-8 -nopgbrk -layout $inputPath -";
    
    $output = shell_exec($command . ' 2>nul');
    
    if ($output === null || mb_strlen(trim($output)) < 10) {
        // Tentar sem -layout (modo simples)
        $command = "$pdftotext -enc UTF-8 -nopgbrk $inputPath -";
        $output = shell_exec($command . ' 2>nul');
    }
    
    if ($output !== null && mb_strlen(trim($output)) >= 10) {
        return $output;
    }
    
    return false;
}

/**
 * Extrai texto usando smalot/pdfparser (fallback PHP puro).
 */
function extractWithPdfParser(string $pdfPath): string {
    $parser = new Parser();
    $pdf    = $parser->parseFile($pdfPath);
    return $pdf->getText();
}

// ═══════════════════════════════════════════════════════════════
// PIPELINE DE NORMALIZAÇÃO DE TEXTO PARA TTS
// ═══════════════════════════════════════════════════════════════

/**
 * Pipeline completo de normalização do texto extraído de PDF para TTS.
 */
function normalizeTextForTTS(string $text, string $debugLog = ''): string {
    $logStep = function($step, $text) use ($debugLog) {
        if ($debugLog) {
            $len = mb_strlen($text);
            $err = preg_last_error();
            file_put_contents($debugLog, date('H:i:s') . " [NORM-$step] len=$len, preg_err=$err\n", FILE_APPEND);
        }
    };

    $logStep('START', $text);

    // ── ETAPA 1: Normalização Unicode NFC ──
    if (function_exists('normalizer_normalize')) {
        $normalized = \Normalizer::normalize($text, \Normalizer::FORM_C);
        if ($normalized !== false) {
            $text = $normalized;
        }
    }
    $logStep('1-NFC', $text);

    // ── ETAPA 2: Correção de acentos corrompidos de PDF ──
    $text = fixPdfCorruptedAccents($text);
    $logStep('2-ACCENTS', $text);

    // ── ETAPA 3: Correção de hifenização (palavras quebradas entre linhas) ──
    $text = preg_replace('/(\p{L})-\s*\n\s*(\p{L})/u', '$1$2', $text) ?? $text;
    $logStep('3-HYPHEN', $text);

    // ── ETAPA 4: Normalizar quebras de linha ──
    $text = preg_replace('/\r\n|\r/', "\n", $text) ?? $text;
    $logStep('4-NEWLINE', $text);
    
    // ── ETAPA 5: Remoção de cabeçalhos/rodapés repetidos ──
    $text = removeRepeatedHeadersFooters($text);
    $logStep('5-HEADERS', $text);

    // ── ETAPA 6: Remoção de caracteres decorativos ──
    $text = preg_replace('/^[\s]*[═=\-_\*~]{3,}[\s]*$/mu', '', $text) ?? $text;
    $logStep('6a-DECO', $text);
    $text = preg_replace('/^[\s]*[•●◦▪▸►▹‣⁃∙·]\s*/mu', '', $text) ?? $text;
    $logStep('6b-BULLETS', $text);
    $text = preg_replace('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f\xad]/', '', $text) ?? $text;
    $logStep('6c-CTRL', $text);
    $text = preg_replace('/[\x{200B}-\x{200D}\x{FEFF}\x{00AD}]/u', '', $text) ?? $text;
    $logStep('6d-ZWS', $text);

    // ── ETAPA 7: Normalização de espaços ──
    $text = preg_replace('/[^\S\n]+/', ' ', $text) ?? $text;
    $logStep('7a-SPACES', $text);
    $text = preg_replace('/\n{3,}/', "\n\n", $text) ?? $text;
    $logStep('7b-BLANKS', $text);

    // ── ETAPA 8: Tratamento de abreviações PT-BR ──
    $text = handleAbbreviations($text);
    $logStep('8-ABBREV', $text);

    // ── ETAPA 9: Normalização de números e valores ──
    $text = normalizeNumbers($text);
    $logStep('9-NUMBERS', $text);

    // ── ETAPA 10: Pontuação inteligente para pausas naturais no TTS ──
    $text = addSmartPunctuation($text);
    $logStep('10-PUNCT', $text);

    // ── ETAPA 11: Limpeza final ──
    $text = trim($text);
    
    // Garantir que o texto termine com pontuação
    if (!empty($text) && !preg_match('/[.!?…]$/u', $text)) {
        $text .= '.';
    }
    $logStep('11-FINAL', $text);

    return $text;
}

/**
 * Corrige padrões comuns de acentos corrompidos na extração de PDF.
 */
function fixPdfCorruptedAccents(string $text): string {
    // Padrões de cedilha corrompida
    $text = str_replace(['c¸', 'C¸'], ['ç', 'Ç'], $text);
    $text = str_replace(['c¸', 'C¸'], ['ç', 'Ç'], $text); // variante
    
    // Padrões de til corrompido (˜ + vogal)
    $tilPatterns = [
        '/(?:˜|~)\s*a/' => 'ã', '/(?:˜|~)\s*A/' => 'Ã',
        '/(?:˜|~)\s*o/' => 'õ', '/(?:˜|~)\s*O/' => 'Õ',
        '/(?:˜|~)\s*n/' => 'ñ', '/(?:˜|~)\s*N/' => 'Ñ',
        '/a\s*(?:˜|~)/' => 'ã', '/A\s*(?:˜|~)/' => 'Ã',
        '/o\s*(?:˜|~)/' => 'õ', '/O\s*(?:˜|~)/' => 'Õ',
    ];
    foreach ($tilPatterns as $pattern => $replacement) {
        $text = preg_replace($pattern, $replacement, $text);
    }
    
    // Padrões de acento agudo corrompido (´ + vogal)
    $acutePatterns = [
        '/(?:´)\s*a/' => 'á', '/(?:´)\s*A/' => 'Á',
        '/(?:´)\s*e/' => 'é', '/(?:´)\s*E/' => 'É',
        '/(?:´)\s*i/' => 'í', '/(?:´)\s*I/' => 'Í',
        '/(?:´)\s*o/' => 'ó', '/(?:´)\s*O/' => 'Ó',
        '/(?:´)\s*u/' => 'ú', '/(?:´)\s*U/' => 'Ú',
        '/a\s*(?:´)/' => 'á', '/A\s*(?:´)/' => 'Á',
        '/e\s*(?:´)/' => 'é', '/E\s*(?:´)/' => 'É',
        '/i\s*(?:´)/' => 'í', '/I\s*(?:´)/' => 'Í',
        '/o\s*(?:´)/' => 'ó', '/O\s*(?:´)/' => 'Ó',
        '/u\s*(?:´)/' => 'ú', '/U\s*(?:´)/' => 'Ú',
    ];
    foreach ($acutePatterns as $pattern => $replacement) {
        $text = preg_replace($pattern, $replacement, $text);
    }
    
    // Padrões de acento circunflexo corrompido (ˆ + vogal)
    $circumflexPatterns = [
        '/(?:ˆ)\s*a/' => 'â', '/(?:ˆ)\s*A/' => 'Â',
        '/(?:ˆ)\s*e/' => 'ê', '/(?:ˆ)\s*E/' => 'Ê',
        '/(?:ˆ)\s*o/' => 'ô', '/(?:ˆ)\s*O/' => 'Ô',
        '/a\s*(?:ˆ)/' => 'â', '/A\s*(?:ˆ)/' => 'Â',
        '/e\s*(?:ˆ)/' => 'ê', '/E\s*(?:ˆ)/' => 'Ê',
        '/o\s*(?:ˆ)/' => 'ô', '/O\s*(?:ˆ)/' => 'Ô',
    ];
    foreach ($circumflexPatterns as $pattern => $replacement) {
        $text = preg_replace($pattern, $replacement, $text);
    }
    
    // Padrões de crase corrompida (` + a)
    $text = preg_replace('/(?:`)\s*a/', 'à', $text);
    $text = preg_replace('/(?:`)\s*A/', 'À', $text);
    $text = preg_replace('/a\s*(?:`)/', 'à', $text);

    // Padrões de trema corrompida (¨ + u) — raro mas existe
    $text = preg_replace('/(?:¨)\s*u/', 'ü', $text);
    $text = preg_replace('/(?:¨)\s*U/', 'Ü', $text);

    // fi/fl ligatures comuns em PDFs
    $text = str_replace(['ﬁ', 'ﬂ', 'ﬀ', 'ﬃ', 'ﬄ'], ['fi', 'fl', 'ff', 'ffi', 'ffl'], $text);

    return $text;
}

/**
 * Remove cabeçalhos e rodapés repetidos (padrão de PDFs paginados).
 */
function removeRepeatedHeadersFooters(string $text): string {
    $lines = explode("\n", $text);
    
    // Padrões comuns de cabeçalho/rodapé
    $patterns = [
        '/^\s*p[áa]gina\s+\d+\s*(de\s+\d+)?\s*$/iu',           // "Página X de Y"
        '/^\s*\d+\s*\/\s*\d+\s*$/u',                              // "X/Y"
        '/^\s*-?\s*\d+\s*-?\s*$/u',                                // "- 1 -" ou só "1"
        '/^\s*\d+\s*$/u',                                          // Número solto (possível paginação)
        '/^\s*(?:copyright|©|todos os direitos|all rights)\b/iu', // Copyright
    ];
    
    $filtered = [];
    foreach ($lines as $line) {
        $trimmed = trim($line);
        if (empty($trimmed)) {
            $filtered[] = $line;
            continue;
        }
        
        $isHeaderFooter = false;
        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $trimmed)) {
                // Só remove se a linha for curta (< 30 chars) — evita falsos positivos
                if (mb_strlen($trimmed) < 30) {
                    $isHeaderFooter = true;
                    break;
                }
            }
        }
        
        if (!$isHeaderFooter) {
            $filtered[] = $line;
        }
    }
    
    return implode("\n", $filtered);
}

/**
 * Trata abreviações comuns em PT-BR para evitar corte de frase no TTS.
 * O TTS interpreta "." como fim de frase — precisamos prevenir isso.
 */
function handleAbbreviations(string $text): string {
    // Lista de abreviações que NÃO devem causar pausa como fim de frase
    // NOTA: Apenas ASCII aqui para evitar problemas com \b em regex Unicode
    $abbreviations = [
        // Títulos
        'Dr', 'Dra', 'Sr', 'Sra', 'Srta', 'Prof', 'Profa',
        'Eng', 'Arq', 'Adv',
        // Jurídicas
        'Art', 'Inc', 'Par', 'Cap', 'Sec',
        // Graus e medidas
        'Fig', 'Tab', 'Ex', 'Obs', 'Ref', 'Vol', 'Ed',
        // Meses abreviados
        'Jan', 'Fev', 'Mar', 'Abr', 'Mai', 'Jun',
        'Jul', 'Ago', 'Set', 'Out', 'Nov', 'Dez',
        // Outros comuns
        'Av', 'Rod', 'Km', 'Tel', 'Fax',
        'Depto', 'Dept', 'Ltda', 'Ltd', 'Cia',
        'etc', 'vs',
    ];
    
    foreach ($abbreviations as $abbr) {
        $pattern = '/\b(' . preg_quote($abbr, '/') . ')\.\s+(?=[A-ZÁÉÍÓÚÂÊÔÃÕÇ])/u';
        $text = preg_replace($pattern, '$1 ', $text) ?? $text;
    }
    
    // Tratar "nº" e "n°" → "número"
    $text = preg_replace('/[Nn][ºo°]\s*/u', 'número ', $text) ?? $text;
    
    // Expandir abreviações comuns para melhor pronúncia
    $expansions = [
        '/\betc\.\s/iu' => 'etcétera. ',
        '/\bvs\.\s/iu' => 'versus ',
        '/\bp\.\s*ex\.\s/iu' => 'por exemplo, ',
        '/\bi\.\s*e\.\s/iu' => 'isto é, ',
        '/\bobs\.\s*:/iu' => 'observação: ',
        '/\bref\.\s/iu' => 'referência ',
        '/\bcf\.\s/iu' => 'conforme ',
        '/\bap\.\s/iu' => 'apud ',
        '/\bop\.\s*cit\.\s/iu' => 'obra citada, ',
        '/\bibid\.\s/iu' => 'ibidem, ',
    ];
    
    foreach ($expansions as $pattern => $replacement) {
        $text = preg_replace($pattern, $replacement, $text) ?? $text;
    }
    
    return $text;
}

/**
 * Normaliza números e valores monetários para pronúncia natural no TTS.
 */
function normalizeNumbers(string $text): string {
    // R$ 1.500,00 → "1500 reais"
    $text = preg_replace_callback('/R\$\s*([\d.]+),(\d{2})/', function($m) {
        $inteiro = str_replace('.', '', $m[1]);
        $centavos = intval($m[2]);
        $result = $inteiro . ' reais';
        if ($centavos > 0) {
            $result .= ' e ' . $centavos . ' centavos';
        }
        return $result;
    }, $text) ?? $text;
    
    // US$ similar
    $text = preg_replace_callback('/US\$\s*([\d,.]+)/', function($m) {
        return str_replace(',', ' ', $m[1]) . ' dólares';
    }, $text) ?? $text;
    
    // Porcentagens: "50%" → "50 por cento"
    $text = preg_replace('/(\d+(?:[,.]\d+)?)\s*%/', '$1 por cento', $text) ?? $text;
    
    // Números ordinais: 1º, 2ª, 3º
    $text = preg_replace('/(\d+)\s*[ºª]/', '$1°', $text) ?? $text;
    
    // Separadores de milhares (1.500 → 1500)
    $text = preg_replace_callback('/\b(\d{1,3})\.(\d{3})(?:\.(\d{3}))?(?!\d|,\d)/', function($m) {
        $num = $m[1] . $m[2];
        if (isset($m[3])) $num .= $m[3];
        return $num;
    }, $text) ?? $text;
    
    return $text;
}

/**
 * Adiciona pontuação inteligente para criar pausas naturais no TTS.
 * O Edge TTS usa pontuação para determinar ritmo e entonação.
 */
function addSmartPunctuation(string $text): string {
    // Parágrafos que terminam sem pontuação — adicionar ponto
    $text = preg_replace('/([^\s.!?;:,…])(\s*\n\s*\n)/u', '$1.$2', $text) ?? $text;
    
    // Linhas sem pontuação + próxima com maiúscula → ponto + espaço
    $text = preg_replace('/([^\s.!?;:,…\-])\s*\n\s*(?=[A-ZÁÉÍÓÚÂÊÔÃÕÇ])/u', '$1. ', $text) ?? $text;
    
    // Linhas sem pontuação + próxima com minúscula → une linhas
    $text = preg_replace('/([^\s.!?;:,…\-])\s*\n\s*(?=[a-záéíóúâêôãõç])/u', '$1 ', $text) ?? $text;
    
    // Substituir \n\n por pausa
    $text = preg_replace('/\n\n+/', ". ", $text) ?? $text;
    // Limpar pontuações duplicadas
    $text = preg_replace('/\.{2,}/', '...', $text) ?? $text;
    $text = preg_replace('/\.\s*\./', '.', $text) ?? $text;
    
    // Remover \n simples remanescentes
    $text = preg_replace('/(?<![.\n])\n(?!\n)/', ' ', $text) ?? $text;
    
    // Limpar espaços múltiplos
    $text = preg_replace('/ {2,}/', ' ', $text) ?? $text;
    
    // Garantir espaço depois de pontuação
    $text = preg_replace('/([.!?;:,])(?=[^\s.!?;:,\d\n"])/u', '$1 ', $text) ?? $text;
    
    return $text;
}

// ═══════════════════════════════════════════════════════════════
// LÓGICA PRINCIPAL
// ═══════════════════════════════════════════════════════════════

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(false, [], 'Método não permitido. Use POST.');
}

if (!isset($_FILES['pdf']) || $_FILES['pdf']['error'] !== UPLOAD_ERR_OK) {
    $errorMessages = [
        UPLOAD_ERR_INI_SIZE   => 'O arquivo excede o tamanho máximo permitido pelo servidor.',
        UPLOAD_ERR_FORM_SIZE  => 'O arquivo excede o tamanho máximo permitido pelo formulário.',
        UPLOAD_ERR_PARTIAL    => 'O upload foi feito parcialmente.',
        UPLOAD_ERR_NO_FILE    => 'Nenhum arquivo foi enviado.',
        UPLOAD_ERR_NO_TMP_DIR => 'Pasta temporária não encontrada.',
        UPLOAD_ERR_CANT_WRITE => 'Falha ao escrever o arquivo no disco.',
    ];
    $code = $_FILES['pdf']['error'] ?? UPLOAD_ERR_NO_FILE;
    $msg = $errorMessages[$code] ?? 'Erro desconhecido no upload.';
    jsonResponse(false, [], $msg);
}

$finfo = finfo_open(FILEINFO_MIME_TYPE);
$mimeType = finfo_file($finfo, $_FILES['pdf']['tmp_name']);
finfo_close($finfo);

if ($mimeType !== 'application/pdf') {
    jsonResponse(false, [], 'O arquivo enviado não é um PDF válido.');
}

$fileId   = uniqid('pdf_', true);
$pdfPath  = $uploadDir . $fileId . '.pdf';
$mp3Name  = $fileId . '.mp3';
$mp3Path  = $audioDir . $mp3Name;

if (!move_uploaded_file($_FILES['pdf']['tmp_name'], $pdfPath)) {
    jsonResponse(false, [], 'Falha ao salvar o arquivo PDF.');
}

// ═══ ETAPA 1: Extrair texto do PDF ═══
$extractionMethod = 'pdfparser'; // default
$text = '';
$debugLog = $audioDir . 'debug.log';

try {
    // Tentar pdftotext primeiro (Poppler) — qualidade superior
    $pdftotextResult = extractWithPdftotext($pdfPath);
    file_put_contents($debugLog, date('H:i:s') . " [pdftotext] resultado: " . ($pdftotextResult === false ? 'FALSE' : 'OK, len=' . mb_strlen($pdftotextResult)) . "\n", FILE_APPEND);
    if ($pdftotextResult !== false) {
        $text = $pdftotextResult;
        $extractionMethod = 'pdftotext';
    }
} catch (Exception $e) {
    file_put_contents($debugLog, date('H:i:s') . " [pdftotext] EXCEPTION: " . $e->getMessage() . "\n", FILE_APPEND);
}

if (empty(trim($text))) {
    try {
        // Fallback: smalot/pdfparser
        $text = extractWithPdfParser($pdfPath);
        $extractionMethod = 'pdfparser';
        file_put_contents($debugLog, date('H:i:s') . " [pdfparser] len=" . mb_strlen($text) . "\n", FILE_APPEND);
    } catch (Exception $e) {
        file_put_contents($debugLog, date('H:i:s') . " [pdfparser] EXCEPTION: " . $e->getMessage() . "\n", FILE_APPEND);
        @unlink($pdfPath);
        jsonResponse(false, [], 'Erro ao ler o PDF: ' . $e->getMessage());
    }
}

file_put_contents($debugLog, date('H:i:s') . " [PRE-NORM] method=$extractionMethod, len=" . mb_strlen($text) . ", preview=" . mb_substr($text, 0, 200) . "\n", FILE_APPEND);

// ═══ ETAPA 2: Normalizar texto para TTS ═══
$text = normalizeTextForTTS($text, $debugLog);

file_put_contents($debugLog, date('H:i:s') . " [POST-NORM] len=" . mb_strlen($text) . ", preview=" . mb_substr($text, 0, 200) . "\n", FILE_APPEND);

if (empty($text) || mb_strlen($text) < 10) {
    @unlink($pdfPath);
    file_put_contents($debugLog, date('H:i:s') . " [ERRO] Texto vazio após normalização!\n", FILE_APPEND);
    jsonResponse(false, [], 'O PDF não contém texto legível. Pode ser um PDF baseado em imagem (escaneado).');
}

// ═══ ETAPA 3: Preparar conversão assíncrona ═══
$voice = $_POST['voice'] ?? 'pt-BR-FranciscaNeural';
$rate  = $_POST['rate']  ?? '+0%';

$allowedVoices = [
    'pt-BR-FranciscaNeural', 'pt-BR-AntonioNeural', 'pt-BR-BrendaNeural',
    'pt-BR-DonatoNeural', 'pt-BR-ElzaNeural', 'pt-BR-FabioNeural',
    'pt-BR-GiovannaNeural', 'pt-BR-HumbertoNeural', 'pt-BR-JulioNeural',
    'pt-BR-LeilaNeural', 'pt-BR-LeticiaNeural', 'pt-BR-ManuelaNeural',
    'pt-BR-NicolauNeural', 'pt-BR-ThalitaNeural', 'pt-BR-ValerioNeural',
    'pt-BR-YaraNeural',
];

if (!in_array($voice, $allowedVoices)) {
    $voice = 'pt-BR-FranciscaNeural';
}

$rateNum = intval(preg_replace('/[^0-9\-]/', '', $rate));
$rateNum = max(-50, min(50, $rateNum));

// Arquivo de progresso para o polling
$progressFile = $audioDir . $fileId . '.progress.json';

// Salvar texto em arquivo temporário (UTF-8 BOM para garantir encoding)
$textFile = $audioDir . $fileId . '.txt';
file_put_contents($textFile, $text, LOCK_EX);

// Escrever progresso inicial
file_put_contents($progressFile, json_encode([
    'current' => 0,
    'total' => max(1, (int)ceil(mb_strlen($text) / 4000)),
    'percent' => 0,
    'status' => 'starting'
]));

// Salvar metadados do job
$jobFile = $audioDir . $fileId . '.job.json';
file_put_contents($jobFile, json_encode([
    'text_length' => mb_strlen($text),
    'voice' => $voice,
    'text_preview' => mb_substr($text, 0, 200) . (mb_strlen($text) > 200 ? '...' : ''),
    'mp3_name' => $mp3Name,
    'started_at' => time(),
    'extraction_method' => $extractionMethod,
]));

// Montar comando
$scriptPath = escapeshellarg(__DIR__ . '/tts_engine.py');
$outputPath = escapeshellarg($mp3Path);
$voiceArg   = escapeshellarg($voice);
$progressArg = escapeshellarg($progressFile);
$textFileArg = escapeshellarg($textFile);

// Executar em background no Windows
$logFile = $audioDir . $fileId . '.log';
$command = "start /B $pythonCmd $scriptPath --voice $voiceArg --output $outputPath --rate $rateNum --progress $progressArg < $textFileArg > " . escapeshellarg($logFile) . " 2>&1";

pclose(popen($command, 'r'));

// Limpar o PDF
@unlink($pdfPath);

// Retornar job_id para polling
jsonResponse(true, [
    'job_id' => $fileId,
    'text_length' => mb_strlen($text),
    'estimated_chunks' => max(1, (int)ceil(mb_strlen($text) / 4000)),
    'extraction_method' => $extractionMethod,
]);
