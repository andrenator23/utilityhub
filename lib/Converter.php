<?php
/**
 * ConvertKit - Base Converter Class
 * 
 * Abstract base class providing common functionality for all converters.
 */

abstract class Converter
{
    protected string $conversionType;
    protected string $uploadDir;
    protected string $outputDir;
    protected string $dbPath;

    /**
     * @param string $conversionType Unique identifier for this conversion type
     */
    public function __construct(string $conversionType)
    {
        $this->conversionType = $conversionType;
        $this->uploadDir = __DIR__ . '/../uploads';
        $this->outputDir = __DIR__ . '/../output';
        $this->dbPath = __DIR__ . '/../convertkit.db';
    }

    /**
     * Execute the conversion.
     *
     * @param array $file The uploaded file array ($_FILES element)
     * @param array $options Additional options (width, height, format, etc.)
     * @return array{success: bool, output_file?: string, error?: string}
     */
    abstract public function convert(array $file, array $options = []): array;

    /**
     * Get the list of MIME types this converter accepts.
     *
     * @return array<string> List of allowed MIME types
     */
    abstract public function getAllowedMimeTypes(): array;

    /**
     * Get the maximum file size in bytes for this converter.
     *
     * @return int
     */
    public function getMaxFileSize(): int
    {
        $phpMax = ini_get('upload_max_filesize');
        return $this->returnBytes($phpMax);
    }

    /**
     * Validate the uploaded file.
     *
     * @param array $file
     * @return array{valid: bool, error?: string}
     */
    public function validateFile(array $file): array
    {
        if (!isset($file['tmp_name']) || empty($file['tmp_name'])) {
            return ['valid' => false, 'error' => 'No file uploaded.'];
        }

        if ($file['error'] !== UPLOAD_ERR_OK) {
            $messages = [
                UPLOAD_ERR_INI_SIZE => 'File exceeds the PHP upload_max_filesize limit.',
                UPLOAD_ERR_FORM_SIZE => 'File exceeds the form MAX_FILE_SIZE directive.',
                UPLOAD_ERR_PARTIAL => 'File was only partially uploaded.',
                UPLOAD_ERR_NO_FILE => 'No file was uploaded.',
                UPLOAD_ERR_NO_TMP_DIR => 'Server missing temporary upload directory.',
                UPLOAD_ERR_CANT_WRITE => 'Failed to write file to disk.',
                UPLOAD_ERR_EXTENSION => 'File upload stopped by extension.',
            ];
            $errorMsg = $messages[$file['error']] ?? 'Unknown upload error.';
            return ['valid' => false, 'error' => $errorMsg];
        }

        if ($file['size'] > $this->getMaxFileSize()) {
            return ['valid' => false, 'error' => 'File exceeds the maximum allowed size.'];
        }

        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime = finfo_file($finfo, $file['tmp_name']);
        finfo_close($finfo);

        if (!in_array($mime, $this->getAllowedMimeTypes())) {
            return [
                'valid' => false,
                'error' => 'Invalid file type: ' . htmlspecialchars($mime) . '. Allowed: ' . implode(', ', $this->getAllowedMimeTypes())
            ];
        }

        return ['valid' => true];
    }

    /**
     * Sanitize a filename to prevent path traversal.
     *
     * @param string $filename
     * @return string
     */
    protected function sanitizeFilename(string $filename): string
    {
        // Remove path components
        $filename = basename($filename);
        // Remove null bytes
        $filename = str_replace("\0", '', $filename);
        // Replace potentially dangerous characters
        $filename = preg_replace('/[^\w\.\-]/u', '_', $filename);
        // Limit length
        return substr($filename, 0, 200);
    }

    /**
     * Generate a unique output filename.
     *
     * @param string $prefix
     * @param string $extension
     * @return string
     */
    protected function generateOutputFilename(string $prefix = 'output', string $extension = 'txt'): string
    {
        $timestamp = date('Ymd_His');
        $random = substr(bin2hex(random_bytes(4)), 0, 8);
        return $this->sanitizeFilename("{$prefix}_{$timestamp}_{$random}.{$extension}");
    }

    /**
     * Get the client's IP address (hashed for privacy).
     *
     * @return string
     */
    protected function getIpHash(): string
    {
        $ip = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
        // Also check for proxy headers — but these are easily spoofed, so only use as supplement
        if (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
            $forwardedIps = explode(',', $_SERVER['HTTP_X_FORWARDED_FOR']);
            $ip = trim($forwardedIps[0]);
        } elseif (!empty($_SERVER['HTTP_X_REAL_IP'])) {
            $ip = $_SERVER['HTTP_X_REAL_IP'];
        }
        return hash('sha256', $ip);
    }

    /**
     * Log a conversion to the database.
     *
     * @param string $inputFile Path to the uploaded file
     * @param string $outputFile Path to the output file
     * @param int $inputSize Size of input in bytes
     * @param int $outputSize Size of output in bytes
     * @param string $status 'success' or 'error'
     * @param string|null $errorMessage
     */
    protected function logConversion(
        string $inputFile,
        string $outputFile,
        int $inputSize,
        int $outputSize,
        string $status = 'success',
        ?string $errorMessage = null
    ): void {
        try {
            $db = new SQLite3($this->dbPath);
            $stmt = $db->prepare(
                'INSERT INTO conversions (conversion_type, input_file, output_file, input_size, output_size, status, error_message, ip_hash)
                 VALUES (:type, :input, :output, :input_size, :output_size, :status, :error, :ip_hash)'
            );
            $stmt->bindValue(':type', $this->conversionType, SQLITE3_TEXT);
            $stmt->bindValue(':input', basename($inputFile), SQLITE3_TEXT);
            $stmt->bindValue(':output', basename($outputFile), SQLITE3_TEXT);
            $stmt->bindValue(':input_size', $inputSize, SQLITE3_INTEGER);
            $stmt->bindValue(':output_size', $outputSize, SQLITE3_INTEGER);
            $stmt->bindValue(':status', $status, SQLITE3_TEXT);
            $stmt->bindValue(':error', $errorMessage, SQLITE3_TEXT);
            $stmt->bindValue(':ip_hash', $this->getIpHash(), SQLITE3_TEXT);
            $stmt->execute();
            $db->close();
        } catch (\Exception $e) {
            // Silently fail logging — we don't want a logging failure to break the user experience
            error_log('ConvertKit DB log error: ' . $e->getMessage());
        }
    }

    /**
     * Ensure the upload and output directories exist.
     */
    protected function ensureDirectories(): void
    {
        if (!is_dir($this->uploadDir)) {
            mkdir($this->uploadDir, 0755, true);
        }
        if (!is_dir($this->outputDir)) {
            mkdir($this->outputDir, 0755, true);
        }
    }

    /**
     * Initialize the database and create table if needed.
     */
    public static function initDatabase(): void
    {
        $dbPath = __DIR__ . '/../convertkit.db';
        $schemaPath = __DIR__ . '/../schema.sql';

        try {
            $db = new SQLite3($dbPath);
            $db->exec('PRAGMA journal_mode=WAL');
            $db->exec('PRAGMA foreign_keys=ON');

            if (file_exists($schemaPath)) {
                $schema = file_get_contents($schemaPath);
                $db->exec($schema);
            }

            $db->close();
        } catch (\Exception $e) {
            error_log('ConvertKit DB init error: ' . $e->getMessage());
        }
    }

    /**
     * Convert PHP ini size value (like 2M, 1G) to bytes.
     *
     * @param string $val
     * @return int
     */
    protected function returnBytes(string $val): int
    {
        $val = trim($val);
        if (empty($val)) {
            return 2 * 1024 * 1024; // 2MB default
        }
        $last = strtolower($val[strlen($val) - 1]);
        $val = (int) $val;
        switch ($last) {
            case 'g':
                $val *= 1024;
                // fall through
            case 'm':
                $val *= 1024;
                // fall through
            case 'k':
                $val *= 1024;
        }
        return $val;
    }

    /**
     * Get a human-readable file size string.
     *
     * @param int $bytes
     * @return string
     */
    protected function formatSize(int $bytes): string
    {
        if ($bytes >= 1073741824) {
            return number_format($bytes / 1073741824, 2) . ' GB';
        } elseif ($bytes >= 1048576) {
            return number_format($bytes / 1048576, 2) . ' MB';
        } elseif ($bytes >= 1024) {
            return number_format($bytes / 1024, 2) . ' KB';
        }
        return $bytes . ' bytes';
    }

    /**
     * Check if a command-line tool is available.
     *
     * @param string $command
     * @return bool
     */
    protected static function isToolAvailable(string $command): bool
    {
        $result = shell_exec("which {$command} 2>/dev/null");
        return !empty($result);
    }

    /**
     * Check if the PHP Imagick extension is available and has the requested format.
     *
     * @param string|null $format Check for a specific format (e.g., 'PDF', 'PNG')
     * @return bool
     */
    protected static function isImagickAvailable(?string $format = null): bool
    {
        if (!extension_loaded('imagick')) {
            return false;
        }
        if ($format !== null) {
            try {
                $imagick = new Imagick();
                $formats = $imagick->queryFormats($format);
                return in_array(strtoupper($format), $formats);
            } catch (\Exception $e) {
                return false;
            }
        }
        return true;
    }

    /**
     * Check if GD extension is available.
     *
     * @return bool
     */
    protected static function isGdAvailable(): bool
    {
        return extension_loaded('gd');
    }
}