<?php
/**
 * ConvertKit - Image Compressor
 * 
 * Reduce image file size by adjusting quality and optionally constraining dimensions.
 * Uses GD extension.
 */

class ImageCompress extends Converter
{
    public function __construct()
    {
        parent::__construct('image_compress');
    }

    public function getAllowedMimeTypes(): array
    {
        return [
            'image/jpeg',
            'image/pjpeg',
            'image/png',
            'image/gif',
            'image/webp',
        ];
    }

    public function convert(array $file, array $options = []): array
    {
        $this->ensureDirectories();

        $validation = $this->validateFile($file);
        if (!$validation['valid']) {
            return ['success' => false, 'error' => $validation['error']];
        }

        if (!self::isGdAvailable()) {
            return [
                'success' => false,
                'error' => 'GD extension is not available. Please install php-gd.'
            ];
        }

        $inputPath = $file['tmp_name'];
        $inputSize = $file['size'];
        $inputName = $file['name'];

        $quality = (int)($options['quality'] ?? 60);
        $quality = max(1, min(100, $quality));
        $maxDimension = (int)($options['max_dimension'] ?? 0);

        try {
            // Load source image
            $sourceImage = $this->loadImage($inputPath);
            if (!$sourceImage) {
                throw new \RuntimeException('Failed to load source image.');
            }

            $origWidth = imagesx($sourceImage);
            $origHeight = imagesy($sourceImage);

            $newWidth = $origWidth;
            $newHeight = $origHeight;

            // Apply dimension constraints if specified
            if ($maxDimension > 0 && ($origWidth > $maxDimension || $origHeight > $maxDimension)) {
                $ratio = min($maxDimension / $origWidth, $maxDimension / $origHeight);
                $newWidth = (int)round($origWidth * $ratio);
                $newHeight = (int)round($origHeight * $ratio);
            }

            // Determine output format from source
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            $sourceMime = finfo_file($finfo, $inputPath);
            finfo_close($finfo);

            $mimeToFormat = [
                'image/jpeg' => 'JPEG',
                'image/pjpeg' => 'JPEG',
                'image/png' => 'PNG',
                'image/gif' => 'GIF',
                'image/webp' => 'WEBP',
            ];
            $outputFormat = $mimeToFormat[$sourceMime] ?? 'JPEG';

            // If source is PNG or GIF with transparency and not resizing, keep format
            // For WebP, we need to check support
            if ($outputFormat === 'WEBP' && !function_exists('imagewebp')) {
                $outputFormat = 'JPEG'; // Fallback for WebP
            }

            $ext = strtolower($outputFormat === 'JPEG' ? 'jpg' : $outputFormat);
            $outputFilename = $this->generateOutputFilename(
                pathinfo($inputName, PATHINFO_FILENAME) . '_compressed',
                $ext
            );
            $outputPath = $this->outputDir . '/' . $outputFilename;

            // Create output image
            $resizedImage = imagecreatetruecolor($newWidth, $newHeight);
            if (!$resizedImage) {
                imagedestroy($sourceImage);
                throw new \RuntimeException('Failed to create output image.');
            }

            // Preserve transparency for PNG/GIF/WebP
            if (in_array($outputFormat, ['PNG', 'GIF', 'WEBP'])) {
                imagealphablending($resizedImage, false);
                imagesavealpha($resizedImage, true);
                $transparent = imagecolorallocatealpha($resizedImage, 0, 0, 0, 127);
                imagefill($resizedImage, 0, 0, $transparent);
            } else {
                // Fill with white for JPEG
                $white = imagecolorallocate($resizedImage, 255, 255, 255);
                imagefilledrectangle($resizedImage, 0, 0, $newWidth, $newHeight, $white);
            }

            imagecopyresampled($resizedImage, $sourceImage, 0, 0, 0, 0, $newWidth, $newHeight, $origWidth, $origHeight);

            // Save with compression
            $saved = false;
            switch ($outputFormat) {
                case 'JPEG':
                    $saved = imagejpeg($resizedImage, $outputPath, $quality);
                    break;
                case 'PNG':
                    // PNG quality: 0 (no compression) to 9 (max). Map our percentage inversely.
                    $pngQuality = (int)round((100 - $quality) / 11.11);
                    $pngQuality = max(0, min(9, $pngQuality));
                    $saved = imagepng($resizedImage, $outputPath, $pngQuality);
                    break;
                case 'GIF':
                    // Convert to palette-based for better compression
                    imagetruecolortopalette($resizedImage, true, 256);
                    $saved = imagegif($resizedImage, $outputPath);
                    break;
                case 'WEBP':
                    $saved = imagewebp($resizedImage, $outputPath, $quality);
                    break;
            }

            imagedestroy($sourceImage);
            imagedestroy($resizedImage);

            if (!$saved) {
                throw new \RuntimeException('Failed to save compressed image.');
            }

            $outputSize = filesize($outputPath);

            // If compressed is larger and not intentionally resizing, try harder
            if ($outputSize >= $inputSize && $maxDimension === 0 && $outputFormat !== 'GIF') {
                // Keep original as-is, just copy it
                unlink($outputPath);
                copy($inputPath, $outputPath);
                // Rename to our clean filename
                $outputSize = filesize($outputPath);
            }

            $savingsPercent = $inputSize > 0 ? round((1 - $outputSize / $inputSize) * 100, 1) : 0;

            $this->logConversion($inputPath, $outputPath, $inputSize, $outputSize, 'success');

            return [
                'success' => true,
                'output_file' => $outputFilename,
                'output_size' => $outputSize,
                'input_size' => $inputSize,
                'new_width' => $newWidth,
                'new_height' => $newHeight,
                'savings_percent' => $savingsPercent,
                'format' => $outputFormat,
            ];
        } catch (\Exception $e) {
            $errorMsg = $e->getMessage();
            $this->logConversion($inputPath, '', $inputSize, 0, 'error', $errorMsg);
            return ['success' => false, 'error' => $errorMsg];
        }
    }

    /**
     * Load an image from file.
     */
    private function loadImage(string $path)
    {
        $info = @getimagesize($path);
        if ($info === false) return false;

        return match ($info[2]) {
            IMAGETYPE_JPEG => @imagecreatefromjpeg($path),
            IMAGETYPE_PNG  => @imagecreatefrompng($path),
            IMAGETYPE_GIF  => @imagecreatefromgif($path),
            IMAGETYPE_WEBP => @imagecreatefromwebp($path),
            default        => false,
        };
    }
}