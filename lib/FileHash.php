<?php
/**
 * ConvertKit - File Hash Generator
 * 
 * Generate MD5, SHA-1, SHA-256, SHA-512 checksums for uploaded files.
 * Pure PHP using hash_file function.
 */

class FileHash extends Converter
{
    private array $supportedAlgos = [];

    public function __construct()
    {
        parent::__construct('file_hash');
        $this->supportedAlgos = ['md5', 'sha1', 'sha256', 'sha512'];
    }

    public function getAllowedMimeTypes(): array
    {
        // Accept any file type
        return []; // Empty means all types accepted — overridden in validateFile
    }

    /**
     * Override validation to accept any file type.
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
            return ['valid' => false, 'error' => $messages[$file['error']] ?? 'Unknown upload error.'];
        }

        return ['valid' => true];
    }

    public function getAllowedMimeTypesForValidation(): array
    {
        return []; // Accept all
    }

    public function convert(array $file, array $options = []): array
    {
        $this->ensureDirectories();

        $validation = $this->validateFile($file);
        if (!$validation['valid']) {
            return ['success' => false, 'error' => $validation['error']];
        }

        $inputPath = $file['tmp_name'];
        $inputSize = $file['size'];
        $inputName = $file['name'];

        $algorithm = strtolower($options['algorithm'] ?? 'sha256');
        $algorithm = str_replace('-', '', $algorithm); // Normalize: sha-256 -> sha256

        // Map algorithm names
        $algoMap = [
            'md5' => 'md5',
            'md-5' => 'md5',
            'sha1' => 'sha1',
            'sha-1' => 'sha1',
            'sha256' => 'sha256',
            'sha-256' => 'sha256',
            'sha512' => 'sha512',
            'sha-512' => 'sha512',
        ];

        $algo = $algoMap[$algorithm] ?? 'sha256';
        if (!in_array($algo, $this->supportedAlgos)) {
            return ['success' => false, 'error' => "Unsupported algorithm: {$algorithm}. Supported: md5, sha1, sha256, sha512"];
        }

        try {
            // Compute hash
            $hash = hash_file($algo, $inputPath);
            if ($hash === false) {
                throw new \RuntimeException('Failed to compute file hash.');
            }

            // Also compute all other hashes for display
            $allHashes = [];
            foreach ($this->supportedAlgos as $algoName) {
                $allHashes[$algoName] = hash_file($algoName, $inputPath);
            }

            // Save hash to a text file for download
            $outputContent = "File: {$inputName}\n";
            $outputContent .= "Size: " . $this->formatSize($inputSize) . "\n";
            $outputContent .= "Date: " . date('Y-m-d H:i:s') . "\n";
            $outputContent .= str_repeat('-', 50) . "\n";
            foreach ($allHashes as $algoName => $hashVal) {
                $displayName = strtoupper($algoName === 'sha256' ? 'SHA-256' : ($algoName === 'sha1' ? 'SHA-1' : ($algoName === 'sha512' ? 'SHA-512' : 'MD5')));
                $outputContent .= sprintf("%-10s: %s\n", $displayName, $hashVal);
            }

            $outputFilename = $this->generateOutputFilename(
                pathinfo($inputName, PATHINFO_FILENAME) . '_hash',
                'txt'
            );
            $outputPath = $this->outputDir . '/' . $outputFilename;

            file_put_contents($outputPath, $outputContent);

            $outputSize = filesize($outputPath);
            $this->logConversion($inputPath, $outputPath, $inputSize, $outputSize, 'success');

            return [
                'success' => true,
                'output_file' => $outputFilename,
                'output_size' => $outputSize,
                'input_size' => $inputSize,
                'filename' => $inputName,
                'hashes' => $allHashes,
                'algorithm' => $algo,
            ];
        } catch (\Exception $e) {
            $errorMsg = $e->getMessage();
            $this->logConversion($inputPath, '', $inputSize, 0, 'error', $errorMsg);
            return ['success' => false, 'error' => $errorMsg];
        }
    }

    /**
     * Get supported algorithms.
     */
    public function getSupportedAlgorithms(): array
    {
        return $this->supportedAlgos;
    }

    /**
     * Format file size.
     */
    private function formatSize(int $bytes): string
    {
        if ($bytes >= 1073741824) return number_format($bytes / 1073741824, 2) . ' GB';
        elseif ($bytes >= 1048576) return number_format($bytes / 1048576, 2) . ' MB';
        elseif ($bytes >= 1024) return number_format($bytes / 1024, 2) . ' KB';
        return $bytes . ' B';
    }
}