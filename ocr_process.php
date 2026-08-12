<?php
/**
 * ocr_process.php — Bridge between the browser front-end (index.php) and
 * a local Python PaddleOCR install.
 *
 * Flow: browser POSTs a cropped PNG -> this script saves it to a temp
 * file -> runs ocr_paddle.py via proc_open() with a hard timeout ->
 * parses the JSON that script prints -> returns it to the browser as
 * JSON.
 *
 * SETUP (read this before first use):
 *   1. Install Python 3.9–3.12 if you don't already have it.
 *   2. From a terminal:  pip install paddlepaddle paddleocr
 *      (first run of the app will also auto-download ~50-100MB of model
 *      files the first time each language is used — this needs internet
 *      access once, then it's cached and works offline.)
 *   3. Set $PYTHON_BIN below to the exact path of your python.exe
 *      (Windows/XAMPP often does NOT have python on PATH for Apache).
 *   4. Put this file, ocr_paddle.py, and index.php in the same folder
 *      under htdocs.
 *   5. Make sure php.ini does NOT list proc_open in disable_functions.
 */

header('Content-Type: application/json; charset=utf-8');

// ---------------------------------------------------------------------
// CONFIGURE THIS: full path to your python executable.
// Windows example: 'C:\\Users\\YourName\\AppData\\Local\\Programs\\Python\\Python311\\python.exe'
// macOS/Linux example: 'python3' (usually already on PATH)
$PYTHON_BIN = 'python';
$SCRIPT_PATH = __DIR__ . DIRECTORY_SEPARATOR . 'ocr_paddle.py';
// Hard ceiling on how long we'll wait for the Python process before
// killing it and returning an error. CPU-only PaddleOCR on a large
// photo can genuinely take 30-90s on a modest machine, so this is
// generous — but it must NOT be infinite, or a stuck process leaves
// the browser spinning forever with no feedback.
$TIMEOUT_SECONDS = 90;
// ---------------------------------------------------------------------

function respond_error($message, $httpCode = 400) {
    http_response_code($httpCode);
    echo json_encode(['error' => $message], JSON_UNESCAPED_UNICODE);
    exit;
}

/**
 * Runs $cmd with a hard wall-clock timeout. Unlike shell_exec(), this
 * will actively kill the child process if it runs too long, instead of
 * blocking indefinitely (shell_exec has no built-in timeout, and PHP's
 * max_execution_time does not reliably apply to time spent waiting on
 * an external process).
 * Returns [output, errorMessageOrNull].
 */
function run_with_timeout($cmd, $timeoutSeconds) {
    $descriptors = [
        0 => ['pipe', 'r'],
        1 => ['pipe', 'w'],
        2 => ['pipe', 'w'],
    ];
    $process = proc_open($cmd, $descriptors, $pipes);
    if (!is_resource($process)) {
        return [null, null, 'Failed to start the Python OCR process.'];
    }
    fclose($pipes[0]);
    stream_set_blocking($pipes[1], false);
    stream_set_blocking($pipes[2], false);

    $stdout = '';
    $stderr = '';
    $start = microtime(true);

    while (true) {
        $stdout .= stream_get_contents($pipes[1]);
        $stderr .= stream_get_contents($pipes[2]);

        $status = proc_get_status($process);
        if (!$status['running']) {
            break;
        }
        if (microtime(true) - $start > $timeoutSeconds) {
            proc_terminate($process, 9);
            fclose($pipes[1]);
            fclose($pipes[2]);
            proc_close($process);
            return [null, null, "OCR timed out after {$timeoutSeconds}s. The server may be too slow for this image size, or the Python process is stuck — try a smaller crop, turn off Upscale 2x, or increase \$TIMEOUT_SECONDS in ocr_process.php."];
        }
        usleep(150000); // poll every 150ms
    }

    $stdout .= stream_get_contents($pipes[1]);
    $stderr .= stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    proc_close($process);

    return [$stdout, $stderr, null];
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    respond_error('This endpoint only accepts POST requests.', 405);
}

if (!isset($_FILES['image']) || $_FILES['image']['error'] !== UPLOAD_ERR_OK) {
    respond_error('No image was uploaded (or the upload failed).');
}

if (!is_file($SCRIPT_PATH)) {
    respond_error('ocr_paddle.py not found next to ocr_process.php. Make sure both files are in the same folder.', 500);
}

// Whitelist of PaddleOCR language codes we expose from the UI.
$allowedLangs = ['ch', 'chinese_cht', 'en', 'japan', 'korean'];
$lang = isset($_POST['lang']) ? $_POST['lang'] : 'ch';
if (!in_array($lang, $allowedLangs, true)) {
    $lang = 'ch';
}

// Save the uploaded image to a temp file with a safe, unpredictable name.
$tmpDir = sys_get_temp_dir();
$tmpFile = $tmpDir . DIRECTORY_SEPARATOR . 'ocr_scan_' . bin2hex(random_bytes(8)) . '.png';

if (!move_uploaded_file($_FILES['image']['tmp_name'], $tmpFile)) {
    respond_error('Failed to save the uploaded image to a temp file.', 500);
}

// Don't let PHP's own script timeout (often 30s by default) cut us off
// before our own $TIMEOUT_SECONDS logic gets a chance to run. This has
// no effect if max_execution_time is locked down at the php.ini level
// (rare on local XAMPP dev setups).
set_time_limit($TIMEOUT_SECONDS + 15);

// Build the command. escapeshellarg() quotes each argument safely on
// both Windows and Unix so the image path / python path can contain
// spaces without breaking out of the command. No shell redirection
// needed here — proc_open() gives us stdout/stderr as separate pipes.
$cmd = escapeshellarg($PYTHON_BIN) . ' '
     . escapeshellarg($SCRIPT_PATH) . ' '
     . escapeshellarg($tmpFile) . ' '
     . escapeshellarg($lang);

list($stdout, $stderr, $runError) = run_with_timeout($cmd, $TIMEOUT_SECONDS);

// Clean up the temp file regardless of outcome.
@unlink($tmpFile);

if ($runError !== null) {
    respond_error($runError, 504);
}

if ($stdout === null || trim($stdout) === '') {
    respond_error(
        'The Python OCR script produced no output. Check that: (1) ' .
        '$PYTHON_BIN in ocr_process.php points to a real python.exe, and ' .
        '(2) "pip install paddlepaddle paddleocr" has been run for that ' .
        "python. Stderr from the process: " . substr((string)$stderr, 0, 2000),
        500
    );
}

// ocr_paddle.py may print progress/warning lines before its final JSON
// line (some libraries ignore stderr redirection quirks on Windows) —
// so parse the LAST non-empty line of stdout rather than the whole blob.
$lines = array_values(array_filter(explode("\n", trim($stdout)), fn($l) => trim($l) !== ''));
$lastLine = end($lines);
$decoded = $lastLine !== false ? json_decode(trim($lastLine), true) : null;

if ($decoded === null) {
    respond_error(
        'OCR script did not return valid JSON. Raw stdout: ' . substr($stdout, 0, 1500) .
        ' | stderr: ' . substr((string)$stderr, 0, 1500),
        500
    );
}

if (isset($decoded['error'])) {
    respond_error($decoded['error'], 500);
}

echo json_encode($decoded, JSON_UNESCAPED_UNICODE);