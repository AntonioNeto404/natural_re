<?php
/**
 * process.php — Backend do conversor PDF para Áudio
 * 
 * Extrai texto do PDF usando smalot/pdfparser
 * Inicia conversão Edge TTS em background
 * Retorna um job_id para polling de progresso
 */

require_once __DIR__ . '/vendor/autoload.php';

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
try {
    $parser = new Parser();
    $pdf    = $parser->parseFile($pdfPath);
    $text   = $pdf->getText();
} catch (Exception $e) {
    @unlink($pdfPath);
    jsonResponse(false, [], 'Erro ao ler o PDF: ' . $e->getMessage());
}

$text = preg_replace('/\r\n|\r/', "\n", $text);
$text = preg_replace('/\n{3,}/', "\n\n", $text);
$text = preg_replace('/[^\S\n]+/', ' ', $text);
$text = trim($text);

if (empty($text) || mb_strlen($text) < 10) {
    @unlink($pdfPath);
    jsonResponse(false, [], 'O PDF não contém texto legível. Pode ser um PDF baseado em imagem (escaneado).');
}

// ═══ ETAPA 2: Preparar conversão assíncrona ═══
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

// Salvar texto em arquivo temporário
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
]);
