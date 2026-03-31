<?php
/**
 * status.php — Endpoint de polling para progresso da conversão
 * 
 * Retorna o status atual da conversão em JSON.
 */

header('Content-Type: application/json; charset=utf-8');

$jobId = $_GET['job_id'] ?? '';

if (empty($jobId) || !preg_match('/^pdf_[a-f0-9.]+$/', $jobId)) {
    echo json_encode(['success' => false, 'error' => 'Job ID inválido.']);
    exit;
}

$audioDir = __DIR__ . '/audio/';
$progressFile = $audioDir . $jobId . '.progress.json';
$jobFile = $audioDir . $jobId . '.job.json';
$logFile = $audioDir . $jobId . '.log';
$mp3File = $audioDir . $jobId . '.mp3';
$textFile = $audioDir . $jobId . '.txt';

// Verificar se o job existe
if (!file_exists($jobFile)) {
    echo json_encode(['success' => false, 'error' => 'Job não encontrado.']);
    exit;
}

$jobData = json_decode(file_get_contents($jobFile), true);
$progress = ['current' => 0, 'total' => 1, 'percent' => 0, 'status' => 'starting'];

if (file_exists($progressFile)) {
    $content = @file_get_contents($progressFile);
    if ($content) {
        $parsed = json_decode($content, true);
        if ($parsed) {
            $progress = $parsed;
        }
    }
}

// Verificar se terminou (arquivo MP3 existe e progress diz "done")
$finished = ($progress['status'] === 'done' && file_exists($mp3File) && filesize($mp3File) > 0);

// Verificar se houve erro (log contém erro e não tem MP3)
$error = null;
if (file_exists($logFile)) {
    $log = file_get_contents($logFile);
    if (stripos($log, 'ERRO:') !== false || stripos($log, 'Traceback') !== false) {
        if (!$finished) {
            $error = $log;
        }
    }
    // Se o log diz OK mas o MP3 existe, está tudo certo
    if (stripos($log, 'OK') !== false && file_exists($mp3File) && filesize($mp3File) > 0) {
        $finished = true;
        $progress['status'] = 'done';
        $progress['percent'] = 100;
    }
}

// Timeout: se passou mais de 10 minutos por chunk sem terminar
$elapsed = time() - ($jobData['started_at'] ?? time());
$maxTime = max(600, ($progress['total'] ?? 1) * 120); // 2 min por chunk, mínimo 10 min
if (!$finished && !$error && $elapsed > $maxTime) {
    $error = 'A conversão excedeu o tempo limite. O PDF pode ser muito grande.';
}

$response = [
    'success' => true,
    'data' => [
        'progress' => $progress,
        'finished' => $finished,
        'elapsed' => $elapsed,
    ]
];

if ($finished) {
    $response['data']['audio_url'] = 'audio/' . $jobData['mp3_name'];
    $response['data']['file_size'] = filesize($mp3File);
    $response['data']['text_length'] = $jobData['text_length'];
    $response['data']['voice'] = $jobData['voice'];
    $response['data']['text_preview'] = $jobData['text_preview'] ?? '';
    
    // Limpar arquivos temporários
    @unlink($progressFile);
    @unlink($jobFile);
    @unlink($logFile);
    @unlink($textFile);
}

if ($error) {
    $response['data']['error'] = $error;
    // Limpar em caso de erro
    @unlink($progressFile);
    @unlink($jobFile);
    @unlink($logFile);
    @unlink($textFile);
    @unlink($mp3File);
}

echo json_encode($response, JSON_UNESCAPED_UNICODE);
