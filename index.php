<?php
/**
 * ConvertKit - PHP File Converter
 * 
 * A lightweight, self-hosted web tool for file format conversions.
 * Privacy-first: files never leave the server.
 * 
 * Entry point — all requests route through this file.
 */

// ─── Error Handling ───────────────────────────────────────────────
error_reporting(0);
ini_set('display_errors', '0');
set_error_handler(function ($severity, $message, $file, $line) {
    throw new ErrorException($message, 0, $severity, $file, $line);
});

// ─── Bootstrap ────────────────────────────────────────────────────
require_once __DIR__ . '/lib/Converter.php';
require_once __DIR__ . '/lib/PdfToText.php';
require_once __DIR__ . '/lib/PdfToImage.php';
require_once __DIR__ . '/lib/PdfToDoc.php';
require_once __DIR__ . '/lib/DocToPdf.php';
require_once __DIR__ . '/lib/ImageConverter.php';
require_once __DIR__ . '/lib/ImageResizer.php';
require_once __DIR__ . '/lib/PdfMerge.php';
require_once __DIR__ . '/lib/PdfSplit.php';
require_once __DIR__ . '/lib/ImageToPdf.php';
require_once __DIR__ . '/lib/PdfCompress.php';
require_once __DIR__ . '/lib/ImageCompress.php';
require_once __DIR__ . '/lib/QrCodeGenerator.php';
require_once __DIR__ . '/lib/FileHash.php';
require_once __DIR__ . '/lib/CsvJson.php';
require_once __DIR__ . '/lib/MarkdownHtml.php';
require_once __DIR__ . '/lib/DocumentEditor.php';
require_once __DIR__ . '/lib/ExcelEditor.php';

// Initialize database
Converter::initDatabase();

// ─── Routing ──────────────────────────────────────────────────────
$action = $_GET['action'] ?? '';

if ($action === 'convert' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    handleConversion();
} elseif ($action === 'download') {
    handleDownload();
} elseif ($action === 'donate_qr') {
    handleDonateQr();
} else {
    renderUI();
}

// ─── Handlers ─────────────────────────────────────────────────────

/**
 * Handle a conversion request.
 */
function handleConversion(): void
{
    $type = $_POST['type'] ?? '';
    $result = null;
    $fileKey = 'file';

    try {
        // Handle multi-file upload for image conversions from another page
        // (e.g., from text-to-pdf which doesn't exist)

        switch ($type) {
            case 'pdf_to_text':
                $converter = new PdfToText();
                $result = $converter->convert($_FILES[$fileKey] ?? []);
                break;

            case 'pdf_to_image':
                $converter = new PdfToImage();
                $options = [
                    'format' => $_POST['image_format'] ?? 'JPEG',
                    'resolution' => (int)($_POST['resolution'] ?? 150),
                    'page' => max(0, (int)($_POST['page'] ?? 1) - 1),
                    'all_pages' => isset($_POST['all_pages']),
                ];
                $result = $converter->convert($_FILES[$fileKey] ?? [], $options);
                break;

            case 'pdf_to_doc':
                $converter = new PdfToDoc('doc');
                $result = $converter->convert($_FILES[$fileKey] ?? []);
                break;

            case 'pdf_to_docx':
                $converter = new PdfToDoc('docx');
                $result = $converter->convert($_FILES[$fileKey] ?? []);
                break;

            case 'doc_to_pdf':
            case 'docx_to_pdf':
                $converter = new DocToPdf();
                $result = $converter->convert($_FILES[$fileKey] ?? []);
                break;

            case 'image_convert':
                $converter = new ImageConverter();
                $options = [
                    'format' => $_POST['target_format'] ?? 'PNG',
                    'quality' => (int)($_POST['quality'] ?? 85),
                ];
                $result = $converter->convert($_FILES[$fileKey] ?? [], $options);
                break;

            case 'image_resize':
                $converter = new ImageResizer();
                $options = [
                    'width' => (int)($_POST['width'] ?? 0),
                    'height' => (int)($_POST['height'] ?? 0),
                    'maintain_aspect' => !isset($_POST['no_maintain_aspect']),
                    'format' => $_POST['format'] ?? 'ORIGINAL',
                    'quality' => (int)($_POST['quality'] ?? 85),
                ];
                $result = $converter->convert($_FILES[$fileKey] ?? [], $options);
                break;

            case 'pdf_merge':
                $converter = new PdfMerge();
                $result = $converter->convert([], ['files' => $_FILES['files'] ?? []]);
                break;

            case 'pdf_split':
                $converter = new PdfSplit();
                $result = $converter->convert($_FILES[$fileKey] ?? []);
                break;

            case 'image_to_pdf':
                $converter = new ImageToPdf();
                $options = ['files' => $_FILES['files'] ?? []];
                $result = $converter->convert($_FILES[$fileKey] ?? [], $options);
                break;

            case 'pdf_compress':
                $converter = new PdfCompress();
                $options = ['quality' => $_POST['compression_level'] ?? 'medium'];
                $result = $converter->convert($_FILES[$fileKey] ?? [], $options);
                break;

            case 'image_compress':
                $converter = new ImageCompress();
                $options = [
                    'quality' => (int)($_POST['quality'] ?? 60),
                    'max_dimension' => (int)($_POST['max_dimension'] ?? 0),
                ];
                $result = $converter->convert($_FILES[$fileKey] ?? [], $options);
                break;

            case 'qr_code':
                $converter = new QrCodeGenerator();
                $options = [
                    'text' => $_POST['qr_text'] ?? '',
                    'size' => (int)($_POST['qr_size'] ?? 300),
                    'ecc' => $_POST['qr_ecc'] ?? 'M',
                ];
                $result = $converter->convert([], $options);
                break;

            case 'file_hash':
                $converter = new FileHash();
                $options = ['algorithm' => $_POST['hash_algo'] ?? 'sha256'];
                $result = $converter->convert($_FILES[$fileKey] ?? [], $options);
                break;

            case 'csv_json':
                $converter = new CsvJson();
                $options = [
                    'direction' => $_POST['csv_json_direction'] ?? 'auto',
                    'delimiter' => $_POST['csv_delimiter'] ?? ',',
                    'has_header' => isset($_POST['csv_has_header']),
                    'pretty_print' => isset($_POST['json_pretty']),
                    'text_input' => $_POST['csv_json_text'] ?? '',
                ];
                $result = $converter->convert($_FILES[$fileKey] ?? [], $options);
                break;

            case 'markdown_html':
                $converter = new MarkdownHtml();
                $options = ['text_input' => $_POST['markdown_text'] ?? ''];
                $result = $converter->convert($_FILES[$fileKey] ?? [], $options);
                break;

            case 'document_editor':
                $converter = new DocumentEditor();
                $options = [
                    'html' => $_POST['editor_html'] ?? '',
                    'format' => $_POST['save_format'] ?? 'html',
                    'title' => $_POST['doc_title'] ?? 'Untitled Document',
                ];
                $result = $converter->convert([], $options);
                break;

            case 'excel_editor':
                $converter = new ExcelEditor();
                $action = $_POST['excel_action'] ?? 'read';
                if ($action === 'save') {
                    $dataRaw = $_POST['excel_data'] ?? '[]';
                    $data = json_decode($dataRaw, true);
                    $options = [
                        'action' => 'save',
                        'data' => $data,
                        'format' => $_POST['save_format'] ?? 'csv',
                        'filename' => $_POST['excel_filename'] ?? 'spreadsheet',
                    ];
                } else {
                    $options = [
                        'action' => 'read',
                        'delimiter' => $_POST['csv_delimiter'] ?? ',',
                    ];
                }
                $result = $converter->convert($_FILES[$fileKey] ?? [], $options);
                break;

            default:
                $result = ['success' => false, 'error' => 'Unknown conversion type.'];
        }
    } catch (\Exception $e) {
        $result = ['success' => false, 'error' => 'An internal error occurred. Please try again.'];
    }

    // Store result in session (using a simple file-based approach)
    $sessionId = bin2hex(random_bytes(16));
    $sessionFile = sys_get_temp_dir() . '/ck_' . $sessionId;
    file_put_contents($sessionFile, serialize($result));

    // Redirect back with result
    $queryParams = [
        'result' => $sessionId,
        'type' => $type,
    ];
    if (!empty($_POST['src_tab'])) {
        $queryParams['tab'] = $_POST['src_tab'];
    }

    $redirect = '?' . http_build_query($queryParams);
    header('Location: ' . $redirect);
    exit;
}

/**
 * Handle file download.
 */
function handleDownload(): void
{
    $file = basename($_GET['file'] ?? '');
    if (empty($file)) {
        http_response_code(404);
        echo 'File not specified.';
        exit;
    }

    $outputDir = __DIR__ . '/output';
    $filePath = $outputDir . '/' . $file;

    // Prevent path traversal
    $realPath = realpath($filePath);
    $realOutputDir = realpath($outputDir);
    if ($realPath === false || strpos($realPath, $realOutputDir) !== 0) {
        http_response_code(403);
        echo 'Access denied.';
        exit;
    }

    if (!file_exists($filePath)) {
        http_response_code(404);
        echo 'File not found.';
        exit;
    }

    $mimeTypes = [
        'txt' => 'text/plain',
        'pdf' => 'application/pdf',
        'doc' => 'application/msword',
        'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png' => 'image/png',
        'gif' => 'image/gif',
        'webp' => 'image/webp',
        'html' => 'text/html',
        'htm' => 'text/html',
        'json' => 'application/json',
        'csv' => 'text/csv',
    ];

    $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
    $mime = $mimeTypes[$ext] ?? 'application/octet-stream';

    header('Content-Type: ' . $mime);
    header('Content-Disposition: attachment; filename="' . basename($file) . '"');
    header('Content-Length: ' . filesize($filePath));
    header('Cache-Control: no-cache');

    readfile($filePath);
    exit;
}

/**
 * Handle donate QR code generation.
 */
function handleDonateQr(): void
{
    require_once __DIR__ . '/lib/QrCodeGenerator.php';

    $text = $_GET['text'] ?? '';
    if (empty($text)) {
        http_response_code(400);
        echo 'No text provided.';
        exit;
    }

    if (extension_loaded('gd')) {
        $pngData = QrCodeGenerator::renderQrCodeImage($text, 200, 'M');
        if (!empty($pngData)) {
            header('Content-Type: image/png');
            header('Content-Length: ' . strlen($pngData));
            header('Cache-Control: max-age=3600');
            echo $pngData;
            exit;
        }
    }

    // Fallback: render a simple placeholder
    $size = 200;
    $img = imagecreatetruecolor($size, $size);
    $white = imagecolorallocate($img, 255, 255, 255);
    $gray = imagecolorallocate($img, 200, 200, 200);
    $black = imagecolorallocate($img, 0, 0, 0);
    imagefill($img, 0, 0, $white);
    imagerectangle($img, 0, 0, $size - 1, $size - 1, $gray);
    imagestring($img, 3, 30, $size / 2 - 10, 'QR: ' . substr($text, 0, 20), $gray);
    
    header('Content-Type: image/png');
    imagepng($img);
    imagedestroy($img);
    exit;
}

// ─── Utility ──────────────────────────────────────────────────────

/**
 * Render the main UI.
 */
function renderUI(): void
{
    $result = null;
    $activeTab = 'pdf-to-text';

    // Check for result from session
    if (isset($_GET['result'])) {
        $sessionFile = sys_get_temp_dir() . '/ck_' . preg_replace('/[^a-f0-9]/', '', $_GET['result']);
        if (file_exists($sessionFile)) {
            $resultData = file_get_contents($sessionFile);
            $result = @unserialize($resultData);
            unlink($sessionFile);
        }
        if (isset($_GET['tab'])) {
            $activeTab = $_GET['tab'];
        } elseif (isset($_GET['type'])) {
            $typeToTab = [
                'pdf_to_text' => 'pdf-to-text',
                'pdf_to_image' => 'pdf-to-image',
                'pdf_to_doc' => 'pdf-to-doc',
                'pdf_to_docx' => 'pdf-to-doc',
                'doc_to_pdf' => 'doc-to-pdf',
                'docx_to_pdf' => 'doc-to-pdf',
                'image_convert' => 'image-convert',
                'image_resize' => 'image-resize',
                'pdf_merge' => 'pdf-merge',
                'pdf_split' => 'pdf-split',
                'image_to_pdf' => 'image-to-pdf',
                'pdf_compress' => 'pdf-compress',
                'image_compress' => 'image-compress',
                'qr_code' => 'qr-code',
                'file_hash' => 'file-hash',
                'csv_json' => 'csv-json',
                'markdown_html' => 'markdown-html',
                'document_editor' => 'document-editor',
                'excel_editor' => 'excel-editor',
            ];
            $activeTab = $typeToTab[$_GET['type']] ?? $activeTab;
        }
    }

    // Detect system capabilities
    $hasPdftotext = Converter::isToolAvailable('pdftotext');
    $hasLibreOffice = Converter::isToolAvailable('soffice') || Converter::isToolAvailable('libreoffice');
    $hasImagickPdf = Converter::isImagickAvailable('PDF');
    $hasGhostscript = Converter::isToolAvailable('gs');
    $hasGd = Converter::isGdAvailable();
    $hasWebp = $hasGd && function_exists('imagewebp');
    $hasWkhtmltopdf = Converter::isToolAvailable('wkhtmltopdf');

    // Determine capability messages
    $pdfToTextAvail = $hasPdftotext;
    $pdfToImageAvail = $hasImagickPdf || $hasGhostscript;
    $pdfToDocAvail = $hasLibreOffice;
    $docToPdfAvail = $hasLibreOffice;
    $imageEditAvail = $hasGd;
    $gostscriptAvail = $hasGhostscript;
    $qrAvail = $hasGd;
    $hashAvail = true; // Always available (pure PHP)

    // Load donate config
    $donateConfig = [];
    $donateConfigPath = __DIR__ . '/config/donate.php';
    if (file_exists($donateConfigPath)) {
        $donateConfig = include $donateConfigPath;
        if (!is_array($donateConfig)) $donateConfig = [];
    }

    ?><!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ConvertKit — File Converter</title>
    <meta name="description" content="Privacy-first, self-hosted file converter. Convert PDF, images, and documents — all on your own server.">
    <link rel="stylesheet" href="static/style.css">
    <style>
        /* Additional inline styles if needed */
    </style>
</head>
<body>
    <header class="site-header">
        <h1>📂 ConvertKit</h1>
        <p>Privacy-first file conversion — your files never leave this server</p>
    </header>

    <div class="container">
        <!-- Tool Status Badges -->
        <div class="tool-status">
            <span class="tool-badge <?= $hasGd ? 'available' : 'unavailable' ?>">
                GD: <?= $hasGd ? '✓' : '✗' ?>
            </span>
            <span class="tool-badge <?= $hasImagickPdf ? 'available' : 'unavailable' ?>">
                Imagick PDF: <?= $hasImagickPdf ? '✓' : '✗' ?>
            </span>
            <span class="tool-badge <?= $hasPdftotext ? 'available' : 'unavailable' ?>">
                pdftotext: <?= $hasPdftotext ? '✓' : '✗' ?>
            </span>
            <span class="tool-badge <?= $hasLibreOffice ? 'available' : 'unavailable' ?>">
                LibreOffice: <?= $hasLibreOffice ? '✓' : '✗' ?>
            </span>
            <span class="tool-badge <?= $hasGhostscript ? 'available' : 'unavailable' ?>">
                Ghostscript: <?= $hasGhostscript ? '✓' : '✗' ?>
            </span>
            <span class="tool-badge <?= $hasWebp ? 'available' : 'unavailable' ?>">
                WebP: <?= $hasWebp ? '✓' : '✗' ?>
            </span>
            <span class="tool-badge <?= $hasWkhtmltopdf ? 'available' : 'unavailable' ?>">
                wkhtmltopdf: <?= $hasWkhtmltopdf ? '✓' : '✗' ?>
            </span>
        </div>

        <!-- Tabs -->
        <div class="tabs" role="tablist">
            <button class="tab-btn <?= $activeTab === 'pdf-to-text' ? 'active' : '' ?>" data-tab="pdf-to-text" role="tab" onclick="switchTab('pdf-to-text')">PDF → Text</button>
            <button class="tab-btn <?= $activeTab === 'pdf-to-image' ? 'active' : '' ?>" data-tab="pdf-to-image" role="tab" onclick="switchTab('pdf-to-image')">PDF → Image</button>
            <button class="tab-btn <?= $activeTab === 'pdf-to-doc' ? 'active' : '' ?>" data-tab="pdf-to-doc" role="tab" onclick="switchTab('pdf-to-doc')">PDF ↔ DOC</button>
            <button class="tab-btn <?= $activeTab === 'doc-to-pdf' ? 'active' : '' ?>" data-tab="doc-to-pdf" role="tab" onclick="switchTab('doc-to-pdf')">DOC → PDF</button>
            <button class="tab-btn <?= $activeTab === 'image-convert' ? 'active' : '' ?>" data-tab="image-convert" role="tab" onclick="switchTab('image-convert')">Convert Image</button>
            <button class="tab-btn <?= $activeTab === 'image-resize' ? 'active' : '' ?>" data-tab="image-resize" role="tab" onclick="switchTab('image-resize')">Resize Image</button>
            <button class="tab-btn <?= $activeTab === 'pdf-merge' ? 'active' : '' ?>" data-tab="pdf-merge" role="tab" onclick="switchTab('pdf-merge')">PDF Merge</button>
            <button class="tab-btn <?= $activeTab === 'pdf-split' ? 'active' : '' ?>" data-tab="pdf-split" role="tab" onclick="switchTab('pdf-split')">PDF Split</button>
            <button class="tab-btn <?= $activeTab === 'image-to-pdf' ? 'active' : '' ?>" data-tab="image-to-pdf" role="tab" onclick="switchTab('image-to-pdf')">Image → PDF</button>
            <button class="tab-btn <?= $activeTab === 'pdf-compress' ? 'active' : '' ?>" data-tab="pdf-compress" role="tab" onclick="switchTab('pdf-compress')">Compress PDF</button>
            <button class="tab-btn <?= $activeTab === 'image-compress' ? 'active' : '' ?>" data-tab="image-compress" role="tab" onclick="switchTab('image-compress')">Compress Image</button>
            <button class="tab-btn <?= $activeTab === 'qr-code' ? 'active' : '' ?>" data-tab="qr-code" role="tab" onclick="switchTab('qr-code')">QR Code</button>
            <button class="tab-btn <?= $activeTab === 'file-hash' ? 'active' : '' ?>" data-tab="file-hash" role="tab" onclick="switchTab('file-hash')">File Hash</button>
            <button class="tab-btn <?= $activeTab === 'csv-json' ? 'active' : '' ?>" data-tab="csv-json" role="tab" onclick="switchTab('csv-json')">CSV ↔ JSON</button>
            <button class="tab-btn <?= $activeTab === 'markdown-html' ? 'active' : '' ?>" data-tab="markdown-html" role="tab" onclick="switchTab('markdown-html')">MD → HTML</button>
            <button class="tab-btn <?= $activeTab === 'document-editor' ? 'active' : '' ?>" data-tab="document-editor" role="tab" onclick="switchTab('document-editor')">📝 Document Editor</button>
            <button class="tab-btn <?= $activeTab === 'excel-editor' ? 'active' : '' ?>" data-tab="excel-editor" role="tab" onclick="switchTab('excel-editor')">📊 Excel Editor</button>
            <button class="tab-btn <?= $activeTab === 'donate' ? 'active' : '' ?>" data-tab="donate" role="tab" onclick="switchTab('donate')">❤️ Donate</button>
        </div>

        <!-- Result Display -->
        <?php if ($result !== null): ?>
        <div class="alert alert-<?= $result['success'] ? 'success' : 'error' ?>">
            <?php if ($result['success']): ?>
                <strong>✅ Success!</strong> File converted successfully.
            <?php else: ?>
                <strong>❌ Error:</strong> <?= htmlspecialchars($result['error']) ?>
            <?php endif; ?>
        </div>

        <?php if ($result['success']): ?>
        <div class="result-box">
            <div class="result-details">
                <?php if (isset($result['input_size'])): ?>
                    <span>Input: <?= formatBytes($result['input_size']) ?></span>
                <?php endif; ?>
                <?php if (isset($result['output_size'])): ?>
                    <span>Output: <?= formatBytes($result['output_size']) ?></span>
                <?php endif; ?>
                <?php if (isset($result['new_width']) && isset($result['new_height'])): ?>
                    <span>Dimensions: <?= (int)$result['new_width'] ?> × <?= (int)$result['new_height'] ?>px</span>
                <?php endif; ?>
                <?php if (isset($result['format'])): ?>
                    <span>Format: <?= htmlspecialchars($result['format']) ?></span>
                <?php endif; ?>
                <?php if (isset($result['page_count'])): ?>
                    <span>Pages: <?= (int)$result['page_count'] ?></span>
                <?php endif; ?>
                <?php if (isset($result['files_merged'])): ?>
                    <span>Files merged: <?= (int)$result['files_merged'] ?></span>
                <?php endif; ?>
                <?php if (isset($result['images_used'])): ?>
                    <span>Images: <?= (int)$result['images_used'] ?></span>
                <?php endif; ?>
                <?php if (isset($result['savings_percent'])): ?>
                    <span>Reduced by: <?= htmlspecialchars($result['savings_percent']) ?>%</span>
                <?php endif; ?>
                <?php if (isset($result['row_count'])): ?>
                    <span>Rows: <?= (int)$result['row_count'] ?></span>
                <?php endif; ?>
            </div>

            <?php if (isset($result['hashes']) && is_array($result['hashes'])): ?>
                <div style="font-family: monospace; font-size: 0.8rem; background: #f8f9fa; padding: 0.75rem; border-radius: 4px; margin-bottom: 0.75rem; word-break: break-all;">
                    <strong>Filename:</strong> <?= htmlspecialchars($result['filename'] ?? '') ?><br>
                    <?php foreach ($result['hashes'] as $algo => $hash): ?>
                        <strong><?= strtoupper($algo === 'sha256' ? 'SHA-256' : ($algo === 'sha1' ? 'SHA-1' : ($algo === 'sha512' ? 'SHA-512' : 'MD5'))) ?>:</strong>
                        <?= htmlspecialchars($hash) ?><br>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <?php if (isset($result['html'])): ?>
                <div style="margin-bottom: 0.75rem;">
                    <p style="font-size: 0.8rem; color: var(--gray-500); margin-bottom: 0.5rem;">Preview:</p>
                    <div style="border: 1px solid var(--gray-200); border-radius: 6px; padding: 1rem; max-height: 400px; overflow-y: auto; background: white;">
                        <?= $result['html'] ?>
                    </div>
                </div>
            <?php endif; ?>

            <?php if (isset($result['text'])): ?>
                <p style="font-size: 0.8rem; color: var(--gray-500); margin-bottom: 0.5rem;">
                    Encoded text: <code style="word-break: break-all;"><?= htmlspecialchars(substr($result['text'], 0, 200)) ?><?= strlen($result['text']) > 200 ? '...' : '' ?></code>
                </p>
            <?php endif; ?>

            <?php if (isset($result['data']) && is_array($result['data']) && isset($result['data']['rows'])): ?>
                <div style="margin-bottom: 0.75rem;">
                    <p style="font-size: 0.8rem; color: var(--gray-500); margin-bottom: 0.5rem;">
                        Loaded: <?= htmlspecialchars($result['filename'] ?? '') ?> — <?= count($result['data']['rows']) ?> rows × <?= ($result['data']['maxCol'] ?? 0) + 1 ?> cols
                    </p>
                    <div style="overflow-x: auto; border: 1px solid var(--gray-200); border-radius: 4px; max-height: 300px; overflow-y: auto;">
                        <table style="width:100%; border-collapse: collapse; font-size: 0.8rem;">
                            <thead>
                                <tr style="background: var(--gray-100); position: sticky; top: 0;">
                                    <th style="padding: 4px 8px; border: 1px solid var(--gray-200); min-width: 30px;">#</th>
                                    <?php foreach ($result['data']['columns'] ?? [] as $col): ?>
                                        <th style="padding: 4px 8px; border: 1px solid var(--gray-200);"><?= htmlspecialchars($col) ?></th>
                                    <?php endforeach; ?>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach (array_slice($result['data']['rows'], 0, 50) as $rowIdx => $row): ?>
                                    <tr>
                                        <td style="padding: 4px 8px; border: 1px solid var(--gray-200); color: var(--gray-400);"><?= $rowIdx + 1 ?></td>
                                        <?php foreach ($row as $cell): ?>
                                            <td style="padding: 4px 8px; border: 1px solid var(--gray-200); max-width: 200px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;"><?= htmlspecialchars(mb_substr((string)$cell, 0, 100)) ?></td>
                                        <?php endforeach; ?>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                        <?php if (count($result['data']['rows']) > 50): ?>
                            <p style="padding: 8px; text-align: center; font-size: 0.75rem; color: var(--gray-400);">Showing first 50 of <?= count($result['data']['rows']) ?> rows</p>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endif; ?>

            <?php if (isset($result['output_file'])): ?>
                <a href="?action=download&file=<?= urlencode($result['output_file']) ?>" class="btn btn-success download-link">
                    ⬇ Download <?= htmlspecialchars(basename($result['output_file'])) ?>
                </a>
                <?php
                $ext = strtolower(pathinfo($result['output_file'], PATHINFO_EXTENSION));
                if (in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp'])):
                ?>
                <div class="file-preview">
                    <img src="?action=download&file=<?= urlencode($result['output_file']) ?>" alt="Preview" loading="lazy">
                </div>
                <?php endif; ?>
            <?php elseif (isset($result['output_files'])): ?>
                <p style="margin-bottom: 0.5rem; font-size: 0.85rem; color: var(--gray-500);">Generated files:</p>
                <?php foreach ($result['output_files'] as $of): ?>
                    <a href="?action=download&file=<?= urlencode($of['file']) ?>" class="btn btn-success download-link" style="margin-right: 0.5rem; margin-bottom: 0.5rem;">
                        ⬇ Page <?= (int)$of['page'] ?> (<?= formatBytes($of['size']) ?>)
                    </a>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
        <?php endif; ?>
        <?php endif; ?>

        <!-- Tab: PDF → Text -->
        <div class="tab-content <?= $activeTab === 'pdf-to-text' ? 'active' : '' ?>" id="tab-pdf-to-text" role="tabpanel">
            <div class="converter-panel">
                <h2>📄 PDF → Text</h2>
                <p>Extract plain text content from PDF files.</p>
                <?php if (!$pdfToTextAvail): ?>
                    <div class="alert alert-warning">
                        ⚠️ pdftotext (poppler-utils) is not installed. Install it: <code>sudo apt-get install poppler-utils</code>
                    </div>
                <?php endif; ?>
                <?php renderUploadForm('pdf_to_text', 'pdf-to-text', 'application/pdf'); ?>
            </div>
        </div>

        <!-- Tab: PDF → Image -->
        <div class="tab-content <?= $activeTab === 'pdf-to-image' ? 'active' : '' ?>" id="tab-pdf-to-image" role="tabpanel">
            <div class="converter-panel">
                <h2>🖼 PDF → Image</h2>
                <p>Convert PDF pages to JPEG or PNG images.</p>
                <?php if (!$pdfToImageAvail): ?>
                    <div class="alert alert-warning">
                        ⚠️ No PDF-to-image tool available. Install ImageMagick (php-imagick) or Ghostscript.
                    </div>
                <?php endif; ?>
                <form class="upload-form" method="post" enctype="multipart/form-data" action="?action=convert">
                    <input type="hidden" name="type" value="pdf_to_image">
                    <input type="hidden" name="src_tab" value="pdf-to-image">

                    <div class="form-group">
                        <label for="file_pdf_img">PDF File</label>
                        <input type="file" name="file" id="file_pdf_img" accept=".pdf,application/pdf" required>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label for="image_format">Output Format</label>
                            <select name="image_format" id="image_format">
                                <option value="JPEG">JPEG (.jpg)</option>
                                <option value="PNG">PNG (.png)</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="resolution">Resolution (DPI)</label>
                            <input type="number" name="resolution" id="resolution" value="150" min="72" max="600">
                        </div>
                        <div class="form-group">
                            <label for="page">Page Number</label>
                            <input type="number" name="page" id="page" value="1" min="1">
                        </div>
                    </div>

                    <div class="checkbox-group">
                        <input type="checkbox" name="all_pages" id="all_pages" value="1">
                        <label for="all_pages">Convert all pages</label>
                    </div>

                    <button type="submit" class="btn btn-primary" <?= $pdfToImageAvail ? '' : 'disabled' ?>>
                        Convert to Image
                    </button>
                </form>
            </div>
        </div>

        <!-- Tab: PDF ↔ DOC -->
        <div class="tab-content <?= $activeTab === 'pdf-to-doc' ? 'active' : '' ?>" id="tab-pdf-to-doc" role="tabpanel">
            <div class="converter-panel">
                <h2>📝 PDF → DOC/DOCX</h2>
                <p>Convert PDF files to editable Word documents.</p>
                <?php if (!$pdfToDocAvail): ?>
                    <div class="alert alert-warning">
                        ⚠️ LibreOffice is not installed. Install it: <code>sudo apt-get install libreoffice</code>
                    </div>
                <?php endif; ?>
                <form class="upload-form" method="post" enctype="multipart/form-data" action="?action=convert">
                    <input type="hidden" name="type" value="pdf_to_docx">
                    <input type="hidden" name="src_tab" value="pdf-to-doc">

                    <div class="form-group">
                        <label for="file_pdf_doc">PDF File</label>
                        <input type="file" name="file" id="file_pdf_doc" accept=".pdf,application/pdf" required>
                    </div>

                    <div class="form-group">
                        <label for="doc_format">Output Format</label>
                        <select name="doc_format" id="doc_format" onchange="this.form.type.value = this.value === 'doc' ? 'pdf_to_doc' : 'pdf_to_docx'">
                            <option value="docx">DOCX (Word 2007+)</option>
                            <option value="doc">DOC (Word 97-2003)</option>
                        </select>
                    </div>

                    <button type="submit" class="btn btn-primary" <?= $pdfToDocAvail ? '' : 'disabled' ?>>
                        Convert to Word Document
                    </button>
                </form>
            </div>
        </div>

        <!-- Tab: DOC → PDF -->
        <div class="tab-content <?= $activeTab === 'doc-to-pdf' ? 'active' : '' ?>" id="tab-doc-to-pdf" role="tabpanel">
            <div class="converter-panel">
                <h2>📝 DOC/DOCX → PDF</h2>
                <p>Convert Word documents to PDF files.</p>
                <?php if (!$docToPdfAvail): ?>
                    <div class="alert alert-warning">
                        ⚠️ LibreOffice is not installed. Install it: <code>sudo apt-get install libreoffice</code>
                    </div>
                <?php endif; ?>
                <form class="upload-form" method="post" enctype="multipart/form-data" action="?action=convert">
                    <input type="hidden" name="type" value="doc_to_pdf">
                    <input type="hidden" name="src_tab" value="doc-to-pdf">

                    <div class="form-group">
                        <label for="file_doc">Word Document</label>
                        <input type="file" name="file" id="file_doc" accept=".doc,.docx,application/msword,application/vnd.openxmlformats-officedocument.wordprocessingml.document" required>
                        <span class="hint">Supports .doc and .docx files</span>
                    </div>

                    <button type="submit" class="btn btn-primary" <?= $docToPdfAvail ? '' : 'disabled' ?>>
                        Convert to PDF
                    </button>
                </form>
            </div>
        </div>

        <!-- Tab: Image Convert -->
        <div class="tab-content <?= $activeTab === 'image-convert' ? 'active' : '' ?>" id="tab-image-convert" role="tabpanel">
            <div class="converter-panel">
                <h2>🎨 Convert Image Format</h2>
                <p>Convert images between JPEG, PNG, GIF, and WebP formats.</p>
                <?php if (!$imageEditAvail): ?>
                    <div class="alert alert-warning">
                        ⚠️ GD extension is not available. Install it: <code>sudo apt-get install php-gd</code>
                    </div>
                <?php endif; ?>
                <form class="upload-form" method="post" enctype="multipart/form-data" action="?action=convert">
                    <input type="hidden" name="type" value="image_convert">
                    <input type="hidden" name="src_tab" value="image-convert">

                    <div class="form-group">
                        <label for="file_img_conv">Image File</label>
                        <input type="file" name="file" id="file_img_conv" accept="image/jpeg,image/png,image/gif,image/webp" required>
                        <span class="hint">Supports JPEG, PNG, GIF, WebP</span>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label for="target_format">Convert To</label>
                            <select name="target_format" id="target_format">
                                <option value="JPEG">JPEG (.jpg)</option>
                                <option value="PNG" selected>PNG (.png)</option>
                                <option value="GIF">GIF (.gif)</option>
                                <?php if ($hasWebp): ?>
                                <option value="WEBP">WebP (.webp)</option>
                                <?php endif; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="quality_img_conv">Quality (1-100)</label>
                            <input type="number" name="quality" id="quality_img_conv" value="85" min="1" max="100">
                        </div>
                    </div>

                    <button type="submit" class="btn btn-primary" <?= $imageEditAvail ? '' : 'disabled' ?>>
                        Convert Image
                    </button>
                </form>
            </div>
        </div>

        <!-- Tab: Image Resize -->
        <div class="tab-content <?= $activeTab === 'image-resize' ? 'active' : '' ?>" id="tab-image-resize" role="tabpanel">
            <div class="converter-panel">
                <h2>📐 Resize Image</h2>
                <p>Resize images while preserving aspect ratio (or not).</p>
                <?php if (!$imageEditAvail): ?>
                    <div class="alert alert-warning">
                        ⚠️ GD extension is not available. Install it: <code>sudo apt-get install php-gd</code>
                    </div>
                <?php endif; ?>
                <form class="upload-form" method="post" enctype="multipart/form-data" action="?action=convert">
                    <input type="hidden" name="type" value="image_resize">
                    <input type="hidden" name="src_tab" value="image-resize">

                    <div class="form-group">
                        <label for="file_img_resize">Image File</label>
                        <input type="file" name="file" id="file_img_resize" accept="image/jpeg,image/png,image/gif,image/webp" required>
                        <span class="hint">Supports JPEG, PNG, GIF, WebP</span>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label for="width">Width (px)</label>
                            <input type="number" name="width" id="width" value="" min="1" placeholder="Auto">
                        </div>
                        <div class="form-group">
                            <label for="height">Height (px)</label>
                            <input type="number" name="height" id="height" value="" min="1" placeholder="Auto">
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label for="format_out">Output Format</label>
                            <select name="format" id="format_out">
                                <option value="ORIGINAL">Same as source</option>
                                <option value="JPEG">JPEG (.jpg)</option>
                                <option value="PNG">PNG (.png)</option>
                                <option value="GIF">GIF (.gif)</option>
                                <?php if ($hasWebp): ?>
                                <option value="WEBP">WebP (.webp)</option>
                                <?php endif; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="quality_resize">Quality (1-100)</label>
                            <input type="number" name="quality" id="quality_resize" value="85" min="1" max="100">
                        </div>
                    </div>

                    <div class="checkbox-group">
                        <input type="checkbox" name="no_maintain_aspect" id="no_maintain_aspect" value="1">
                        <label for="no_maintain_aspect">Stretch to fit (don't maintain aspect ratio)</label>
                    </div>

                    <button type="submit" class="btn btn-primary" <?= $imageEditAvail ? '' : 'disabled' ?>>
                        Resize Image
                    </button>
                </form>
            </div>
        </div>

        <!-- Tab: PDF Merge -->
        <div class="tab-content <?= $activeTab === 'pdf-merge' ? 'active' : '' ?>" id="tab-pdf-merge" role="tabpanel">
            <div class="converter-panel">
                <h2>📑 PDF Merge</h2>
                <p>Combine multiple PDF files into a single document. Upload at least two PDFs.</p>
                <?php if (!$gostscriptAvail): ?>
                    <div class="alert alert-warning">
                        ⚠️ Ghostscript is not available. A basic fallback will be used (experimental).
                    </div>
                <?php endif; ?>
                <form class="upload-form" method="post" enctype="multipart/form-data" action="?action=convert">
                    <input type="hidden" name="type" value="pdf_merge">
                    <input type="hidden" name="src_tab" value="pdf-merge">

                    <div class="form-group">
                        <label for="files_merge">PDF Files (select multiple)</label>
                        <input type="file" name="files[]" id="files_merge" accept=".pdf,application/pdf" multiple required>
                        <span class="hint">Select two or more PDF files to merge</span>
                    </div>

                    <button type="submit" class="btn btn-primary">Merge PDFs</button>
                </form>
            </div>
        </div>

        <!-- Tab: PDF Split -->
        <div class="tab-content <?= $activeTab === 'pdf-split' ? 'active' : '' ?>" id="tab-pdf-split" role="tabpanel">
            <div class="converter-panel">
                <h2>✂️ PDF Split</h2>
                <p>Split a PDF file into individual page files.</p>
                <?php if (!$gostscriptAvail): ?>
                    <div class="alert alert-warning">
                        ⚠️ Ghostscript is not available. A basic fallback will be used (experimental).
                    </div>
                <?php endif; ?>
                <?php renderUploadForm('pdf_split', 'pdf-split', '.pdf,application/pdf'); ?>
            </div>
        </div>

        <!-- Tab: Image → PDF -->
        <div class="tab-content <?= $activeTab === 'image-to-pdf' ? 'active' : '' ?>" id="tab-image-to-pdf" role="tabpanel">
            <div class="converter-panel">
                <h2>🖼 Image → PDF</h2>
                <p>Convert one or more images into a single PDF document.</p>
                <?php if (!$imageEditAvail): ?>
                    <div class="alert alert-warning">
                        ⚠️ GD extension is not available. Install it: <code>sudo apt-get install php-gd</code>
                    </div>
                <?php endif; ?>
                <form class="upload-form" method="post" enctype="multipart/form-data" action="?action=convert">
                    <input type="hidden" name="type" value="image_to_pdf">
                    <input type="hidden" name="src_tab" value="image-to-pdf">

                    <div class="form-group">
                        <label for="files_img2pdf">Image Files</label>
                        <input type="file" name="files[]" id="files_img2pdf" accept="image/jpeg,image/png,image/gif,image/webp" multiple required>
                        <span class="hint">Select one or more images. Supported: JPEG, PNG, GIF, WebP</span>
                    </div>

                    <button type="submit" class="btn btn-primary" <?= $imageEditAvail ? '' : 'disabled' ?>>
                        Create PDF
                    </button>
                </form>
            </div>
        </div>

        <!-- Tab: Compress PDF -->
        <div class="tab-content <?= $activeTab === 'pdf-compress' ? 'active' : '' ?>" id="tab-pdf-compress" role="tabpanel">
            <div class="converter-panel">
                <h2>🗜 Compress PDF</h2>
                <p>Reduce PDF file size with configurable compression level.</p>
                <?php if (!$gostscriptAvail): ?>
                    <div class="alert alert-warning">
                        ⚠️ Ghostscript is not available. Install it: <code>sudo apt-get install ghostscript</code>
                    </div>
                <?php endif; ?>
                <form class="upload-form" method="post" enctype="multipart/form-data" action="?action=convert">
                    <input type="hidden" name="type" value="pdf_compress">
                    <input type="hidden" name="src_tab" value="pdf-compress">

                    <div class="form-group">
                        <label for="file_pdf_comp">PDF File</label>
                        <input type="file" name="file" id="file_pdf_comp" accept=".pdf,application/pdf" required>
                    </div>

                    <div class="form-group">
                        <label for="compression_level">Compression Level</label>
                        <select name="compression_level" id="compression_level">
                            <option value="low">Low (max compression, lower quality)</option>
                            <option value="medium" selected>Medium (balanced)</option>
                            <option value="high">High (minimal compression, best quality)</option>
                        </select>
                    </div>

                    <button type="submit" class="btn btn-primary" <?= $gostscriptAvail ? '' : 'disabled' ?>>
                        Compress PDF
                    </button>
                </form>
            </div>
        </div>

        <!-- Tab: Compress Image -->
        <div class="tab-content <?= $activeTab === 'image-compress' ? 'active' : '' ?>" id="tab-image-compress" role="tabpanel">
            <div class="converter-panel">
                <h2>🗜 Compress Image</h2>
                <p>Reduce image file size by adjusting quality and optionally constraining dimensions.</p>
                <?php if (!$imageEditAvail): ?>
                    <div class="alert alert-warning">
                        ⚠️ GD extension is not available. Install it: <code>sudo apt-get install php-gd</code>
                    </div>
                <?php endif; ?>
                <form class="upload-form" method="post" enctype="multipart/form-data" action="?action=convert">
                    <input type="hidden" name="type" value="image_compress">
                    <input type="hidden" name="src_tab" value="image-compress">

                    <div class="form-group">
                        <label for="file_img_comp">Image File</label>
                        <input type="file" name="file" id="file_img_comp" accept="image/jpeg,image/png,image/gif,image/webp" required>
                        <span class="hint">Supports JPEG, PNG, GIF, WebP</span>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label for="quality_comp">Quality (1-100)</label>
                            <input type="number" name="quality" id="quality_comp" value="60" min="1" max="100">
                            <span class="hint">Lower = smaller file, more compression</span>
                        </div>
                        <div class="form-group">
                            <label for="max_dimension">Max Dimension (px)</label>
                            <input type="number" name="max_dimension" id="max_dimension" value="" min="1" placeholder="No limit">
                            <span class="hint">Resize if larger (preserves aspect ratio)</span>
                        </div>
                    </div>

                    <button type="submit" class="btn btn-primary" <?= $imageEditAvail ? '' : 'disabled' ?>>
                        Compress Image
                    </button>
                </form>
            </div>
        </div>

        <!-- Tab: QR Code -->
        <div class="tab-content <?= $activeTab === 'qr-code' ? 'active' : '' ?>" id="tab-qr-code" role="tabpanel">
            <div class="converter-panel">
                <h2>📱 QR Code Generator</h2>
                <p>Generate QR codes from text or URLs. Download as PNG image.</p>
                <?php if (!$qrAvail): ?>
                    <div class="alert alert-warning">
                        ⚠️ GD extension is not available. Install it: <code>sudo apt-get install php-gd</code>
                    </div>
                <?php endif; ?>
                <form class="upload-form" method="post" action="?action=convert">
                    <input type="hidden" name="type" value="qr_code">
                    <input type="hidden" name="src_tab" value="qr-code">

                    <div class="form-group">
                        <label for="qr_text">Text or URL to Encode</label>
                        <textarea name="qr_text" id="qr_text" rows="3" placeholder="Enter text, URL, or any data..." required></textarea>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label for="qr_size">Image Size (px)</label>
                            <input type="number" name="qr_size" id="qr_size" value="300" min="100" max="1000" step="50">
                        </div>
                        <div class="form-group">
                            <label for="qr_ecc">Error Correction</label>
                            <select name="qr_ecc" id="qr_ecc">
                                <option value="L">Low (7%)</option>
                                <option value="M" selected>Medium (15%)</option>
                                <option value="Q">Quartile (25%)</option>
                                <option value="H">High (30%)</option>
                            </select>
                        </div>
                    </div>

                    <button type="submit" class="btn btn-primary" <?= $qrAvail ? '' : 'disabled' ?>>
                        Generate QR Code
                    </button>
                </form>
            </div>
        </div>

        <!-- Tab: File Hash -->
        <div class="tab-content <?= $activeTab === 'file-hash' ? 'active' : '' ?>" id="tab-file-hash" role="tabpanel">
            <div class="converter-panel">
                <h2>🔐 File Hash Generator</h2>
                <p>Generate MD5, SHA-1, SHA-256, and SHA-512 checksums for any file.</p>
                <form class="upload-form" method="post" enctype="multipart/form-data" action="?action=convert">
                    <input type="hidden" name="type" value="file_hash">
                    <input type="hidden" name="src_tab" value="file-hash">

                    <div class="form-group">
                        <label for="file_hash">Choose File</label>
                        <input type="file" name="file" id="file_hash" required>
                        <span class="hint">Any file type accepted</span>
                    </div>

                    <div class="form-group">
                        <label for="hash_algo">Primary Algorithm</label>
                        <select name="hash_algo" id="hash_algo">
                            <option value="sha256">SHA-256</option>
                            <option value="sha1">SHA-1</option>
                            <option value="sha512">SHA-512</option>
                            <option value="md5">MD5</option>
                        </select>
                        <span class="hint">All four hashes will be computed regardless</span>
                    </div>

                    <button type="submit" class="btn btn-primary">Compute Hash</button>
                </form>
            </div>
        </div>

        <!-- Tab: CSV ↔ JSON -->
        <div class="tab-content <?= $activeTab === 'csv-json' ? 'active' : '' ?>" id="tab-csv-json" role="tabpanel">
            <div class="converter-panel">
                <h2>📊 CSV ↔ JSON</h2>
                <p>Convert between CSV and JSON formats. Upload a file or paste data directly.</p>
                <form class="upload-form" method="post" enctype="multipart/form-data" action="?action=convert">
                    <input type="hidden" name="type" value="csv_json">
                    <input type="hidden" name="src_tab" value="csv-json">

                    <div class="form-group">
                        <label for="csv_json_text">Or paste data here:</label>
                        <textarea name="csv_json_text" id="csv_json_text" rows="4" placeholder="Paste CSV or JSON data..."></textarea>
                    </div>

                    <div class="form-group">
                        <label for="csv_json_file">Or upload a file:</label>
                        <input type="file" name="file" id="csv_json_file" accept=".csv,.json,text/csv,text/plain,application/json">
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label for="csv_json_direction">Direction</label>
                            <select name="csv_json_direction" id="csv_json_direction">
                                <option value="auto">Auto-detect</option>
                                <option value="csv_to_json">CSV → JSON</option>
                                <option value="json_to_csv">JSON → CSV</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="csv_delimiter">CSV Delimiter</label>
                            <input type="text" name="csv_delimiter" id="csv_delimiter" value="," maxlength="1" size="2">
                        </div>
                    </div>

                    <div class="checkbox-group">
                        <input type="checkbox" name="csv_has_header" id="csv_has_header" value="1" checked>
                        <label for="csv_has_header">CSV has header row</label>
                    </div>
                    <div class="checkbox-group">
                        <input type="checkbox" name="json_pretty" id="json_pretty" value="1" checked>
                        <label for="json_pretty">Pretty-print JSON</label>
                    </div>

                    <button type="submit" class="btn btn-primary">Convert</button>
                </form>
            </div>
        </div>

        <!-- Tab: Markdown → HTML -->
        <div class="tab-content <?= $activeTab === 'markdown-html' ? 'active' : '' ?>" id="tab-markdown-html" role="tabpanel">
            <div class="converter-panel">
                <h2>📝 Markdown → HTML</h2>
                <p>Convert Markdown text to rendered HTML with a built-in parser.</p>
                <form class="upload-form" method="post" enctype="multipart/form-data" action="?action=convert">
                    <input type="hidden" name="type" value="markdown_html">
                    <input type="hidden" name="src_tab" value="markdown-html">

                    <div class="form-group">
                        <label for="markdown_text">Enter Markdown</label>
                        <textarea name="markdown_text" id="markdown_text" rows="8" placeholder="# Heading&#10;&#10;Write your **Markdown** here..." style="font-family: monospace;"></textarea>
                    </div>

                    <div class="form-group">
                        <label for="markdown_file">Or upload a Markdown file:</label>
                        <input type="file" name="file" id="markdown_file" accept=".md,.markdown,.txt,text/markdown,text/plain">
                    </div>

                    <button type="submit" class="btn btn-primary">Convert to HTML</button>
                </form>
            </div>
        </div>

        <!-- Tab: Document Editor -->
        <div class="tab-content <?= $activeTab === 'document-editor' ? 'active' : '' ?>" id="tab-document-editor" role="tabpanel">
            <div class="converter-panel" style="padding: 0; overflow: hidden;">
                <style>
                    .editor-toolbar { display: flex; flex-wrap: wrap; gap: 2px; padding: 6px 8px; background: #f8f9fa; border-bottom: 1px solid var(--gray-200); position: sticky; top: 0; z-index: 10; }
                    .editor-toolbar .toolbar-group { display: flex; gap: 1px; margin-right: 6px; padding-right: 6px; border-right: 1px solid var(--gray-200); }
                    .editor-toolbar .toolbar-group:last-child { border-right: none; }
                    .editor-toolbar button, .editor-toolbar select { padding: 4px 8px; border: 1px solid transparent; background: transparent; border-radius: 4px; cursor: pointer; font-size: 13px; color: var(--gray-700); min-width: 28px; text-align: center; }
                    .editor-toolbar button:hover, .editor-toolbar select:hover { background: var(--gray-200); }
                    .editor-toolbar button:active { background: var(--gray-300); }
                    .editor-toolbar select { font-size: 12px; padding: 3px 4px; }
                    #editor-canvas { min-height: 500px; max-height: 70vh; overflow-y: auto; padding: 30px 40px; outline: none; line-height: 1.6; font-size: 11pt; font-family: 'Times New Roman', Times, serif; color: #1f2937; }
                    #editor-canvas:empty:before { content: 'Start typing...'; color: var(--gray-400); }
                    #editor-canvas h1 { font-size: 24pt; font-weight: bold; margin: 24pt 0 12pt 0; }
                    #editor-canvas h2 { font-size: 18pt; font-weight: bold; margin: 18pt 0 10pt 0; }
                    #editor-canvas h3 { font-size: 14pt; font-weight: bold; margin: 14pt 0 8pt 0; }
                    #editor-canvas p { margin: 0 0 1em 0; }
                    #editor-canvas ul, #editor-canvas ol { margin: 0 0 1em 0; padding-left: 2em; }
                    #editor-canvas blockquote { border-left: 4px solid var(--gray-300); margin: 1em 0; padding: 0.5em 1em; color: var(--gray-600); background: var(--gray-50); }
                    .editor-footer { display: flex; flex-wrap: wrap; gap: 8px; padding: 10px 12px; background: var(--gray-50); border-top: 1px solid var(--gray-200); align-items: center; }
                    .editor-footer label { font-size: 0.8rem; font-weight: 600; color: var(--gray-700); }
                    .editor-footer select, .editor-footer input { padding: 6px 8px; border: 1px solid var(--gray-300); border-radius: 4px; font-size: 0.8rem; }
                    .editor-footer .btn { padding: 6px 16px; }
                    @media (max-width: 640px) {
                        .editor-toolbar { padding: 4px; gap: 1px; }
                        .editor-toolbar .toolbar-group { margin-right: 3px; padding-right: 3px; }
                        .editor-toolbar button { padding: 4px 6px; font-size: 12px; min-width: 24px; }
                        #editor-canvas { padding: 15px 20px; min-height: 350px; }
                    }
                </style>
                <div class="editor-toolbar" id="editor-toolbar">
                    <div class="toolbar-group">
                        <select id="font-size-select" title="Font Size">
                            <option value="h1">Heading 1</option>
                            <option value="h2">Heading 2</option>
                            <option value="h3">Heading 3</option>
                            <option value="p" selected>Normal</option>
                        </select>
                    </div>
                    <div class="toolbar-group">
                        <button type="button" onclick="execCmd('bold')" title="Bold"><strong>B</strong></button>
                        <button type="button" onclick="execCmd('italic')" title="Italic"><em>I</em></button>
                        <button type="button" onclick="execCmd('underline')" title="Underline"><u>U</u></button>
                        <button type="button" onclick="execCmd('strikeThrough')" title="Strikethrough"><s>S</s></button>
                    </div>
                    <div class="toolbar-group">
                        <button type="button" onclick="execCmd('insertUnorderedList')" title="Bullet List">•≡</button>
                        <button type="button" onclick="execCmd('insertOrderedList')" title="Numbered List">1.</button>
                    </div>
                    <div class="toolbar-group">
                        <button type="button" onclick="execCmd('justifyLeft')" title="Align Left">≡</button>
                        <button type="button" onclick="execCmd('justifyCenter')" title="Center">≡</button>
                        <button type="button" onclick="execCmd('justifyRight')" title="Align Right">≡</button>
                        <button type="button" onclick="execCmd('justifyFull')" title="Justify">≡</button>
                    </div>
                    <div class="toolbar-group">
                        <button type="button" onclick="insertLink()" title="Insert Link">🔗</button>
                        <button type="button" onclick="execCmd('removeFormat')" title="Remove Formatting">✕</button>
                    </div>
                    <div class="toolbar-group">
                        <button type="button" onclick="execCmd('undo')" title="Undo">↩</button>
                        <button type="button" onclick="execCmd('redo')" title="Redo">↪</button>
                    </div>
                </div>

                <form id="editor-form" method="post" action="?action=convert" onsubmit="return prepareEditorSave(event)">
                    <input type="hidden" name="type" value="document_editor">
                    <input type="hidden" name="src_tab" value="document-editor">
                    <textarea name="editor_html" id="editor-html-input" style="display:none;"></textarea>

                    <div id="editor-canvas" contenteditable="true"></div>

                    <div class="editor-footer">
                        <div style="display:flex;align-items:center;gap:6px;flex-wrap:wrap;">
                            <label for="doc_title">Title:</label>
                            <input type="text" name="doc_title" id="doc_title" value="My Document" style="max-width:200px;">
                        </div>
                        <div style="display:flex;align-items:center;gap:6px;flex-wrap:wrap;">
                            <label for="save_format">Save as:</label>
                            <select name="save_format" id="save_format">
                                <option value="html">HTML</option>
                                <option value="pdf">PDF</option>
                                <option value="docx">DOCX</option>
                                <option value="doc">DOC</option>
                                <option value="txt">TXT</option>
                            </select>
                        </div>
                        <button type="submit" class="btn btn-primary" id="editor-save-btn">💾 Save Document</button>
                    </div>
                </form>

                <script>
                function execCmd(command, value) {
                    document.execCommand(command, false, value || null);
                    document.getElementById('editor-canvas').focus();
                }

                function insertLink() {
                    var url = prompt('Enter URL:', 'https://');
                    if (url && url.trim()) {
                        execCmd('createLink', url.trim());
                    }
                }

                // Font size selector
                document.getElementById('font-size-select').addEventListener('change', function() {
                    var val = this.value;
                    if (val === 'p') {
                        execCmd('formatBlock', '<p>');
                    } else {
                        execCmd('formatBlock', '<' + val + '>');
                    }
                    this.value = 'p'; // Reset to normal
                });

                // Keyboard shortcuts
                document.getElementById('editor-canvas').addEventListener('keydown', function(e) {
                    if (e.ctrlKey || e.metaKey) {
                        switch(e.key.toLowerCase()) {
                            case 'b': e.preventDefault(); execCmd('bold'); break;
                            case 'i': e.preventDefault(); execCmd('italic'); break;
                            case 'u': e.preventDefault(); execCmd('underline'); break;
                        }
                    }
                });

                function prepareEditorSave(e) {
                    var canvas = document.getElementById('editor-canvas');
                    var input = document.getElementById('editor-html-input');
                    input.value = canvas.innerHTML;
                    return true;
                }

                // Set initial content
                document.addEventListener('DOMContentLoaded', function() {
                    var canvas = document.getElementById('editor-canvas');
                    if (canvas.innerHTML.trim() === '') {
                        canvas.innerHTML = '<p>Start writing your document here...</p>';
                    }
                });
                </script>
            </div>
        </div>

        <!-- Tab: Excel Editor -->
        <div class="tab-content <?= $activeTab === 'excel-editor' ? 'active' : '' ?>" id="tab-excel-editor" role="tabpanel">
            <div class="converter-panel">
                <style>
                    .excel-toolbar { display: flex; flex-wrap: wrap; gap: 3px; margin-bottom: 8px; padding: 6px; background: var(--gray-50); border-radius: 6px; border: 1px solid var(--gray-200); }
                    .excel-toolbar button { padding: 4px 10px; border: 1px solid var(--gray-200); background: white; border-radius: 4px; cursor: pointer; font-size: 12px; color: var(--gray-700); }
                    .excel-toolbar button:hover { background: var(--gray-100); }
                    .excel-toolbar .sep { width: 1px; background: var(--gray-200); margin: 0 4px; }
                    .excel-table-wrap { overflow: auto; max-height: 60vh; border: 1px solid var(--gray-200); border-radius: 4px; }
                    .excel-table { border-collapse: collapse; width: 100%; font-size: 13px; font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', monospace; }
                    .excel-table th { background: var(--gray-100); padding: 4px 6px; border: 1px solid var(--gray-300); font-weight: 600; font-size: 11px; color: var(--gray-600); position: sticky; top: 0; z-index: 2; min-width: 40px; }
                    .excel-table th.row-header { left: 0; z-index: 3; min-width: 30px; }
                    .excel-table td { padding: 3px 6px; border: 1px solid var(--gray-200); min-width: 80px; outline: none; }
                    .excel-table td:focus { background: #e8f4fd; box-shadow: inset 0 0 0 2px var(--primary); }
                    .excel-table td.selected { background: #e8f4fd; }
                    .excel-footer { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 10px; padding: 10px; background: var(--gray-50); border-radius: 6px; border: 1px solid var(--gray-200); align-items: center; }
                    .excel-footer label { font-size: 0.8rem; font-weight: 600; color: var(--gray-700); }
                    .excel-footer select, .excel-footer input { padding: 6px 8px; border: 1px solid var(--gray-300); border-radius: 4px; font-size: 0.8rem; }
                    @media (max-width: 640px) {
                        .excel-toolbar button { padding: 4px 6px; font-size: 11px; }
                        .excel-table td { min-width: 60px; font-size: 12px; }
                    }
                </style>

                <!-- Upload Form -->
                <form class="upload-form" method="post" enctype="multipart/form-data" action="?action=convert" style="margin-bottom: 12px;">
                    <input type="hidden" name="type" value="excel_editor">
                    <input type="hidden" name="excel_action" value="read">
                    <input type="hidden" name="src_tab" value="excel-editor">

                    <div class="form-row">
                        <div class="form-group">
                            <label for="file_excel">Open Spreadsheet</label>
                            <input type="file" name="file" id="file_excel" accept=".xlsx,.xls,.csv" required>
                            <span class="hint">Supports .xlsx, .csv (LibreOffice recommended for .xls)</span>
                        </div>
                        <div class="form-group" style="max-width: 100px;">
                            <label for="csv_delimiter_excel">CSV Delimiter</label>
                            <input type="text" name="csv_delimiter" id="csv_delimiter_excel" value="," maxlength="1" size="2">
                        </div>
                    </div>
                    <button type="submit" class="btn btn-primary">📂 Open File</button>
                </form>

                <!-- Editor -->
                <div id="excel-editor-area" style="<?= (isset($result['data']) && is_array($result['data']) && isset($result['data']['rows'])) ? '' : 'display:none;' ?>">
                    <div class="excel-toolbar" id="excel-toolbar">
                        <button type="button" onclick="excelBold()" title="Bold"><strong>B</strong></button>
                        <button type="button" onclick="excelItalic()" title="Italic"><em>I</em></button>
                        <span class="sep"></span>
                        <button type="button" onclick="excelAddRow()" title="Add Row">+ Row</button>
                        <button type="button" onclick="excelAddCol()" title="Add Column">+ Col</button>
                        <button type="button" onclick="excelDelRow()" title="Delete Row">− Row</button>
                        <button type="button" onclick="excelDelCol()" title="Delete Column">− Col</button>
                        <span class="sep"></span>
                        <button type="button" onclick="excelClear()" title="Clear All">🗑 Clear</button>
                    </div>

                    <div class="excel-table-wrap">
                        <table class="excel-table" id="excel-table">
                            <thead id="excel-thead"></thead>
                            <tbody id="excel-tbody"></tbody>
                        </table>
                    </div>

                    <div class="excel-footer">
                        <div style="display:flex;align-items:center;gap:6px;">
                            <label for="excel_filename">Filename:</label>
                            <input type="text" id="excel_filename" value="spreadsheet" style="max-width:180px;">
                        </div>
                        <div style="display:flex;align-items:center;gap:6px;">
                            <label for="excel_save_format">Save as:</label>
                            <select id="excel_save_format">
                                <option value="xlsx">.xlsx</option>
                                <option value="csv">.csv</option>
                                <option value="json">.json</option>
                            </select>
                        </div>
                        <button type="button" class="btn btn-primary" onclick="excelSave()">💾 Save</button>
                    </div>
                </div>

                <script>
                // ─── Spreadsheet Data ──────────────────────────
                var excelData = <?php
                    if (isset($result['data']) && is_array($result['data']) && isset($result['data']['rows'])) {
                        echo json_encode($result['data']['rows']);
                    } else {
                        echo '[]';
                    }
                ?>;
                var excelColCount = <?= (isset($result['data']) && isset($result['data']['maxCol'])) ? ((int)$result['data']['maxCol'] + 1) : 0 ?>;

                // ─── Render ────────────────────────────────────
                function excelRender() {
                    var thead = document.getElementById('excel-thead');
                    var tbody = document.getElementById('excel-tbody');
                    thead.innerHTML = '';
                    tbody.innerHTML = '';

                    if (excelData.length === 0) {
                        document.getElementById('excel-editor-area').style.display = 'none';
                        return;
                    }

                    document.getElementById('excel-editor-area').style.display = 'block';

                    // Determine column count
                    if (excelColCount <= 0) {
                        for (var i = 0; i < excelData.length; i++) {
                            if (excelData[i].length > excelColCount) excelColCount = excelData[i].length;
                        }
                    }

                    // Normalize row widths
                    for (var i = 0; i < excelData.length; i++) {
                        while (excelData[i].length < excelColCount) excelData[i].push('');
                    }

                    // Header row
                    var headerRow = document.createElement('tr');
                    var cornerTh = document.createElement('th');
                    cornerTh.className = 'row-header';
                    cornerTh.textContent = '#';
                    headerRow.appendChild(cornerTh);
                    for (var c = 0; c < excelColCount; c++) {
                        var th = document.createElement('th');
                        th.textContent = excelColToLetter(c);
                        headerRow.appendChild(th);
                    }
                    thead.appendChild(headerRow);

                    // Data rows
                    for (var r = 0; r < excelData.length; r++) {
                        var tr = document.createElement('tr');
                        var rowTh = document.createElement('th');
                        rowTh.className = 'row-header';
                        rowTh.textContent = r + 1;
                        tr.appendChild(rowTh);

                        for (var c = 0; c < excelColCount; c++) {
                            var td = document.createElement('td');
                            td.contentEditable = true;
                            td.textContent = excelData[r][c] || '';
                            td.dataset.row = r;
                            td.dataset.col = c;
                            // Handle cell changes
                            td.addEventListener('blur', function() {
                                var row = parseInt(this.dataset.row);
                                var col = parseInt(this.dataset.col);
                                if (!isNaN(row) && !isNaN(col)) {
                                    excelData[row][col] = this.textContent;
                                }
                            });
                            // Keyboard navigation
                            td.addEventListener('keydown', function(e) {
                                var row = parseInt(this.dataset.row);
                                var col = parseInt(this.dataset.col);
                                if (isNaN(row) || isNaN(col)) return;

                                var nextCell = null;
                                if (e.key === 'Tab') {
                                    e.preventDefault();
                                    if (e.shiftKey) {
                                        if (col > 0) nextCell = getCell(row, col - 1);
                                        else if (row > 0) nextCell = getCell(row - 1, excelColCount - 1);
                                    } else {
                                        if (col < excelColCount - 1) nextCell = getCell(row, col + 1);
                                        else if (row < excelData.length - 1) nextCell = getCell(row + 1, 0);
                                    }
                                } else if (e.key === 'Enter') {
                                    e.preventDefault();
                                    if (row < excelData.length - 1) nextCell = getCell(row + 1, col);
                                }
                                if (nextCell) { nextCell.focus(); }
                            });
                            tr.appendChild(td);
                        }
                        tbody.appendChild(tr);
                    }
                }

                function getCell(row, col) {
                    var tbody = document.getElementById('excel-tbody');
                    var tr = tbody.children[row];
                    if (!tr) return null;
                    // Skip row header (th)
                    var cells = tr.querySelectorAll('td');
                    return cells[col] || null;
                }

                function excelColToLetter(n) {
                    var s = '';
                    n++;
                    while (n > 0) {
                        n--;
                        s = String.fromCharCode(65 + (n % 26)) + s;
                        n = Math.floor(n / 26);
                    }
                    return s;
                }

                // ─── Toolbar Actions ──────────────────────────
                function excelAddRow() {
                    var newRow = [];
                    for (var c = 0; c < excelColCount; c++) newRow.push('');
                    excelData.push(newRow);
                    excelRender();
                }

                function excelAddCol() {
                    excelColCount++;
                    for (var r = 0; r < excelData.length; r++) {
                        excelData[r].push('');
                    }
                    excelRender();
                }

                function excelDelRow() {
                    if (excelData.length <= 1) return;
                    excelData.pop();
                    excelRender();
                }

                function excelDelCol() {
                    if (excelColCount <= 1) return;
                    excelColCount--;
                    for (var r = 0; r < excelData.length; r++) {
                        excelData[r].pop();
                    }
                    excelRender();
                }

                function excelClear() {
                    if (!confirm('Clear all data?')) return;
                    excelData = [];
                    excelColCount = 0;
                    excelRender();
                }

                function excelBold() {
                    var sel = window.getSelection();
                    if (sel.rangeCount > 0) {
                        document.execCommand('bold', false, null);
                    }
                }

                function excelItalic() {
                    var sel = window.getSelection();
                    if (sel.rangeCount > 0) {
                        document.execCommand('italic', false, null);
                    }
                }

                // ─── Save ─────────────────────────────────────
                function excelSave() {
                    var format = document.getElementById('excel_save_format').value;
                    var filename = document.getElementById('excel_filename').value || 'spreadsheet';

                    // Read current data from table
                    var tbody = document.getElementById('excel-tbody');
                    var rows = tbody.querySelectorAll('tr');
                    var data = [];
                    for (var r = 0; r < rows.length; r++) {
                        var cells = rows[r].querySelectorAll('td');
                        var row = [];
                        for (var c = 0; c < cells.length; c++) {
                            row.push(cells[c].textContent);
                        }
                        data.push(row);
                    }

                    // Create form and submit
                    var form = document.createElement('form');
                    form.method = 'post';
                    form.action = '?action=convert';

                    var typeInput = document.createElement('input');
                    typeInput.type = 'hidden';
                    typeInput.name = 'type';
                    typeInput.value = 'excel_editor';
                    form.appendChild(typeInput);

                    var actionInput = document.createElement('input');
                    actionInput.type = 'hidden';
                    actionInput.name = 'excel_action';
                    actionInput.value = 'save';
                    form.appendChild(actionInput);

                    var tabInput = document.createElement('input');
                    tabInput.type = 'hidden';
                    tabInput.name = 'src_tab';
                    tabInput.value = 'excel-editor';
                    form.appendChild(tabInput);

                    var formatInput = document.createElement('input');
                    formatInput.type = 'hidden';
                    formatInput.name = 'save_format';
                    formatInput.value = format;
                    form.appendChild(formatInput);

                    var filenameInput = document.createElement('input');
                    filenameInput.type = 'hidden';
                    filenameInput.name = 'excel_filename';
                    filenameInput.value = filename;
                    form.appendChild(filenameInput);

                    var dataInput = document.createElement('input');
                    dataInput.type = 'hidden';
                    dataInput.name = 'excel_data';
                    dataInput.value = JSON.stringify({rows: data});
                    form.appendChild(dataInput);

                    document.body.appendChild(form);
                    form.submit();
                }

                // ─── Init ─────────────────────────────────────
                document.addEventListener('DOMContentLoaded', function() {
                    excelRender();
                });
                </script>
            </div>
        </div>

        <!-- Tab: Donate -->
        <div class="tab-content <?= $activeTab === 'donate' ? 'active' : '' ?>" id="tab-donate" role="tabpanel">
            <div class="converter-panel">
                <style>
                    .donate-cards { display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 16px; }
                    .donate-card { background: white; border: 1px solid var(--gray-200); border-radius: 10px; padding: 20px; text-align: center; transition: box-shadow 0.2s; }
                    .donate-card:hover { box-shadow: var(--shadow-lg); }
                    .donate-card h3 { font-size: 1.2rem; margin-bottom: 12px; color: var(--gray-800); }
                    .donate-card .icon { font-size: 2rem; margin-bottom: 8px; }
                    .donate-card .address { font-family: monospace; font-size: 0.75rem; background: var(--gray-50); padding: 8px; border-radius: 6px; word-break: break-all; margin: 8px 0; border: 1px solid var(--gray-200); }
                    .donate-card .copy-btn { font-size: 0.75rem; padding: 4px 12px; cursor: pointer; border: 1px solid var(--gray-300); background: white; border-radius: 4px; color: var(--gray-600); }
                    .donate-card .copy-btn:hover { background: var(--gray-100); }
                    .donate-card .qr-placeholder { width: 150px; height: 150px; margin: 12px auto; background: var(--gray-50); border: 1px dashed var(--gray-300); border-radius: 8px; display: flex; align-items: center; justify-content: center; font-size: 0.75rem; color: var(--gray-400); }
                    .donate-card .qr-placeholder img { width: 150px; height: 150px; border-radius: 4px; }
                    .donate-card .paypal-btn { display: inline-block; padding: 10px 24px; background: #0070ba; color: white; border-radius: 6px; text-decoration: none; font-weight: 600; margin-top: 8px; }
                    .donate-card .paypal-btn:hover { background: #003087; }
                    .donate-card p { color: var(--gray-500); font-size: 0.85rem; margin-bottom: 12px; }
                </style>

                <h2 style="text-align:center; margin-bottom: 4px;">☕ Support ConvertKit</h2>
                <p style="text-align:center; color: var(--gray-500); font-size: 0.9rem; margin-bottom: 20px;">
                    If you find this tool useful, consider supporting development!
                </p>

                <div class="donate-cards">
                    <?php if (!empty($donateConfig['paypal_email']) || !empty($donateConfig['paypal_url'])): ?>
                    <!-- PayPal -->
                    <div class="donate-card">
                        <div class="icon">💳</div>
                        <h3>PayPal</h3>
                        <p>Donate via PayPal to support ongoing development.</p>
                        <?php if (!empty($donateConfig['paypal_url'])): ?>
                            <a href="<?= htmlspecialchars($donateConfig['paypal_url']) ?>" target="_blank" rel="noopener" class="paypal-btn">☕ Donate with PayPal</a>
                        <?php elseif (!empty($donateConfig['paypal_email'])): ?>
                            <a href="https://www.paypal.com/donate/?business=<?= urlencode($donateConfig['paypal_email']) ?>" target="_blank" rel="noopener" class="paypal-btn">☕ Donate with PayPal</a>
                        <?php endif; ?>
                    </div>
                    <?php endif; ?>

                    <?php if (!empty($donateConfig['btc_address'])): ?>
                    <!-- Bitcoin -->
                    <div class="donate-card">
                        <div class="icon">₿</div>
                        <h3>Bitcoin (BTC)</h3>
                        <p>Send BTC directly to this address:</p>
                        <div class="address" id="btc-address"><?= htmlspecialchars($donateConfig['btc_address']) ?></div>
                        <button class="copy-btn" onclick="copyBtc()" id="btc-copy-btn">📋 Copy Address</button>
                        <div>
                            <?php
                            $btcQrUrl = '?action=donate_qr&text=' . urlencode($donateConfig['btc_address']);
                            ?>
                            <img src="<?= $btcQrUrl ?>" alt="BTC QR Code" style="width:150px;height:150px;margin-top:12px;border-radius:4px;" loading="lazy" onerror="this.parentElement.innerHTML='<div class=\'qr-placeholder\'>QR unavailable<br>(GD required)</div>'">
                        </div>
                        <script>
                        function copyBtc() {
                            var addr = document.getElementById('btc-address');
                            if (!addr) return;
                            if (navigator.clipboard && navigator.clipboard.writeText) {
                                navigator.clipboard.writeText(addr.textContent.trim()).then(function() {
                                    var btn = document.getElementById('btc-copy-btn');
                                    btn.textContent = '✅ Copied!';
                                    setTimeout(function() { btn.textContent = '📋 Copy Address'; }, 2000);
                                });
                            } else {
                                // Fallback
                                var ta = document.createElement('textarea');
                                ta.value = addr.textContent.trim();
                                document.body.appendChild(ta);
                                ta.select();
                                document.execCommand('copy');
                                document.body.removeChild(ta);
                                var btn = document.getElementById('btc-copy-btn');
                                btn.textContent = '✅ Copied!';
                                setTimeout(function() { btn.textContent = '📋 Copy Address'; }, 2000);
                            }
                        }
                        </script>
                    </div>
                    <?php endif; ?>

                    <?php if (!empty($donateConfig['gcash_name']) || !empty($donateConfig['gcash_qr'])): ?>
                    <!-- GCash -->
                    <div class="donate-card">
                        <div class="icon">📱</div>
                        <h3><?= htmlspecialchars($donateConfig['gcash_name'] ?? 'GCash') ?></h3>
                        <p>Scan the QR code to send a donation via GCash.</p>
                        <div>
                            <?php
                            $gcashQrPath = $donateConfig['gcash_qr'] ?? 'static/qr-gcash.png';
                            $gcashFullPath = __DIR__ . '/' . $gcashQrPath;
                            if (file_exists($gcashFullPath)):
                            ?>
                            <img src="<?= htmlspecialchars($gcashQrPath) ?>" alt="GCash QR" style="width:150px;height:150px;margin-top:8px;border-radius:4px;" loading="lazy">
                            <?php else: ?>
                            <div class="qr-placeholder">GCash QR not configured<br><span style="font-size:0.7rem;">Place QR at <?= htmlspecialchars($gcashQrPath) ?></span></div>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php endif; ?>

                    <?php if (!empty($donateConfig['maya_name']) || !empty($donateConfig['maya_qr'])): ?>
                    <!-- Maya -->
                    <div class="donate-card">
                        <div class="icon">💳</div>
                        <h3><?= htmlspecialchars($donateConfig['maya_name'] ?? 'Maya') ?></h3>
                        <p>Scan the QR code to send a donation via Maya.</p>
                        <div>
                            <?php
                            $mayaQrPath = $donateConfig['maya_qr'] ?? 'static/qr-maya.png';
                            $mayaFullPath = __DIR__ . '/' . $mayaQrPath;
                            if (file_exists($mayaFullPath)):
                            ?>
                            <img src="<?= htmlspecialchars($mayaQrPath) ?>" alt="Maya QR" style="width:150px;height:150px;margin-top:8px;border-radius:4px;" loading="lazy">
                            <?php else: ?>
                            <div class="qr-placeholder">Maya QR not configured<br><span style="font-size:0.7rem;">Place QR at <?= htmlspecialchars($mayaQrPath) ?></span></div>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php endif; ?>
                </div>

                <?php
                // Check if any payment methods are configured
                $hasAnyPayment = !empty($donateConfig['paypal_email']) || !empty($donateConfig['paypal_url']) || 
                                 !empty($donateConfig['btc_address']) || 
                                 !empty($donateConfig['gcash_name']) || !empty($donateConfig['maya_name']);
                if (!$hasAnyPayment):
                ?>
                <div class="alert alert-info" style="text-align:center; margin-top: 16px;">
                    <strong>📝 Not configured yet</strong><br>
                    <span style="font-size:0.85rem;">
                        The site owner hasn't set up payment details yet.<br>
                        Edit <code>config/donate.php</code> to add your PayPal, BTC, GCash or Maya information.
                    </span>
                </div>
                <?php endif; ?>

                <p style="text-align:center; margin-top:20px; font-size:0.8rem; color: var(--gray-400);">
                    ConvertKit is free &amp; open-source. Your donations help keep it running! ❤️
                </p>
            </div>
        </div>
    </div>

    <!-- Result auto-scroll -->
    <?php if ($result !== null): ?>
    <script>
        window.addEventListener('DOMContentLoaded', function() {
            const alerts = document.querySelectorAll('.alert');
            if (alerts.length > 0) {
                alerts[0].scrollIntoView({ behavior: 'smooth', block: 'center' });
            }
        });
    </script>
    <?php endif; ?>

    <footer class="site-footer">
        <p>ConvertKit — Self-hosted file converter. Your files stay on your server. 🔒</p>
        <p><a href="https://github.com/your-org/convertkit" target="_blank" rel="noopener">GitHub</a></p>
    </footer>

    <script>
    function switchTab(tabId) {
        // Update tab buttons
        document.querySelectorAll('.tab-btn').forEach(function(btn) {
            btn.classList.remove('active');
        });
        document.querySelector('.tab-btn[data-tab="' + tabId + '"]').classList.add('active');

        // Update tab panels
        document.querySelectorAll('.tab-content').forEach(function(panel) {
            panel.classList.remove('active');
        });
        document.getElementById('tab-' + tabId).classList.add('active');

        // Update URL
        var url = new URL(window.location);
        url.searchParams.set('tab', tabId);
        window.history.replaceState({}, '', url);
    }

    // Handle form submission — show loading state
    document.querySelectorAll('.upload-form').forEach(function(form) {
        form.addEventListener('submit', function() {
            var btn = this.querySelector('.btn');
            if (btn) {
                btn.disabled = true;
                btn.innerHTML = '<span class="spinner"></span> Converting...';
            }
        });
    });
    </script>
</body>
</html>
<?php
}

// ─── Helper Functions ─────────────────────────────────────────────

/**
 * Render a simple upload form for a given conversion type.
 */
function renderUploadForm(string $conversionType, string $tabId, string $acceptMime): void
{
?>
<form class="upload-form" method="post" enctype="multipart/form-data" action="?action=convert">
    <input type="hidden" name="type" value="<?= $conversionType ?>">
    <input type="hidden" name="src_tab" value="<?= $tabId ?>">

    <div class="form-group">
        <label for="file_<?= $tabId ?>">Choose File</label>
        <input type="file" name="file" id="file_<?= $tabId ?>" accept="<?= $acceptMime ?>" required>
    </div>

    <button type="submit" class="btn btn-primary">Convert</button>
</form>
<?php
}

/**
 * Format bytes to human-readable string.
 */
function formatBytes(int $bytes): string
{
    if ($bytes >= 1073741824) {
        return number_format($bytes / 1073741824, 2) . ' GB';
    } elseif ($bytes >= 1048576) {
        return number_format($bytes / 1048576, 2) . ' MB';
    } elseif ($bytes >= 1024) {
        return number_format($bytes / 1024, 2) . ' KB';
    }
    return $bytes . ' B';
}