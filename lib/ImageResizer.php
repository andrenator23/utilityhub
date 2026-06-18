<?php
/**
 * ConvertKit - Image Resizer
 * 
 * Resizes images while preserving aspect ratio using GD.
 */

class ImageResizer extends Converter
{
    public function __construct()
    {
        parent::__construct('image_resize');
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

        $targetWidth = (int)($options['width'] ?? 0);
        $targetHeight = (int)($options['height'] ?? 0);
        $maintainAspect = !isset($options['maintain_aspect']) || (bool)$options['maintain_aspect'];
        $outputFormat = strtoupper($options['format'] ?? 'ORIGINAL');
        $quality = (int)($options['quality'] ?? 85);

        if ($targetWidth <= 0 && $targetHeight <= 0) {
            return ['success' => false, 'error' => 'Please specify a target width and/or height.'];
        }

        try {
            // Load source image
            $sourceImage = $this->loadImage($inputPath);
            if (!$sourceImage) {
                throw new \RuntimeException('Failed to load source image.');
            }

            $origWidth = imagesx($sourceImage);
            $origHeight = imagesy($sourceImage);

            // Calculate new dimensions
            if ($maintainAspect) {
                $newDimensions = $this->calculateAspectRatio($origWidth, $origHeight, $targetWidth, $targetHeight);
                $newWidth = $newDimensions['width'];
                $newHeight = $newDimensions['height'];
            } else {
                $newWidth = $targetWidth > 0 ? $targetWidth : $origWidth;
                $newHeight = $targetHeight > 0 ? $targetHeight : $origHeight;
            }

            // Determine output format
            $sourceExt = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
            if ($outputFormat === 'ORIGINAL') {
                $mimeToFormat = [
                    'image/jpeg' => 'JPEG',
                    'image/pjpeg' => 'JPEG',
                    'image/png' => 'PNG',
                    'image/gif' => 'GIF',
                    'image/webp' => 'WEBP',
                ];
                $finfo = finfo_open(FILEINFO_MIME_TYPE);
                $sourceMime = finfo_file($finfo, $inputPath);
                finfo_close($finfo);
                $outputFormat = $mimeToFormat[$sourceMime] ?? 'JPEG';
            }

            $ext = strtolower($outputFormat === 'JPEG' ? 'jpg' : $outputFormat);
            $outputFilename = $this->generateOutputFilename('resized', $ext);
            $outputPath = $this->outputDir . '/' . $outputFilename;

            // Create output image
            $resizedImage = imagecreatetruecolor($newWidth, $newHeight);
            if (!$resizedImage) {
                imagedestroy($sourceImage);
                throw new \RuntimeException('Failed to create resized image.');
            }

            // Preserve transparency for formats that support it
            if (in_array($outputFormat, ['PNG', 'GIF', 'WEBP'])) {
                imagealphablending($resizedImage, false);
                imagesavealpha($resizedImage, true);
                $transparent = imagecolorallocatealpha($resizedImage, 0, 0, 0, 127);
                imagefill($resizedImage, 0, 0, $transparent);
            }

            imagecopyresampled($resizedImage, $sourceImage, 0, 0, 0, 0, $newWidth, $newHeight, $origWidth, $origHeight);

            // Save
            $saved = false;
            switch ($outputFormat) {
                case 'JPEG':
                    $saved = imagejpeg($resizedImage, $outputPath, $quality);
                    break;
                case 'PNG':
                    $pngQuality = (int)(($quality - 100) / 10);
                    $pngQuality = max(0, min(9, -$pngQuality));
                    $saved = imagepng($resizedImage, $outputPath, $pngQuality);
                    break;
                case 'GIF':
                    $saved = imagegif($resizedImage, $outputPath);
                    break;
                case 'WEBP':
                    $saved = imagewebp($resizedImage, $outputPath, $quality);
                    break;
                default:
                    $saved = imagejpeg($resizedImage, $outputPath, $quality);
                    break;
            }

            imagedestroy($sourceImage);
            imagedestroy($resizedImage);

            if (!$saved) {
                throw new \RuntimeException('Failed to save resized image.');
            }

            $outputSize = filesize($outputPath);
            $this->logConversion($inputPath, $outputPath, $inputSize, $outputSize, 'success');

            return [
                'success' => true,
                'output_file' => $outputFilename,
                'output_size' => $outputSize,
                'input_size' => $inputSize,
                'new_width' => $newWidth,
                'new_height' => $newHeight,
                'format' => $outputFormat,
            ];
        } catch (\Exception $e) {
            $errorMsg = $e->getMessage();
            $this->logConversion($inputPath, '', $inputSize, 0, 'error', $errorMsg);
            return ['success' => false, 'error' => $errorMsg];
        }
    }

    /**
     * Calculate new dimensions maintaining aspect ratio.
     *
     * @param int $origWidth
     * @param int $origHeight
     * @param int $targetWidth
     * @param int $targetHeight
     * @return array{width: int, height: int}
     */
    private function calculateAspectRatio(int $origWidth, int $origHeight, int $targetWidth, int $targetHeight): array
    {
        if ($targetWidth <= 0 && $targetHeight <= 0) {
            return ['width' => $origWidth, 'height' => $origHeight];
        }

        $ratio = $origWidth / $origHeight;

        if ($targetWidth > 0 && $targetHeight > 0) {
            // Both dimensions specified — fit within bounds
            $wRatio = $targetWidth / $origWidth;
            $hRatio = $targetHeight / $origHeight;
            $scale = min($wRatio, $hRatio);
            return [
                'width' => (int)round($origWidth * $scale),
                'height' => (int)round($origHeight * $scale),
            ];
        }

        if ($targetWidth > 0) {
            return [
                'width' => $targetWidth,
                'height' => (int)round($targetWidth / $ratio),
            ];
        }

        return [
            'width' => (int)round($targetHeight * $ratio),
            'height' => $targetHeight,
        ];
    }

    /**
     * Load an image from file.
     *
     * @param string $path
     * @return \GdImage|false
     */
    private function loadImage(string $path)
    {
        $info = @getimagesize($path);
        if ($info === false) {
            return false;
        }

        switch ($info[2]) {
            case IMAGETYPE_JPEG:
                return @imagecreatefromjpeg($path);
            case IMAGETYPE_PNG:
                return @imagecreatefrompng($path);
            case IMAGETYPE_GIF:
                return @imagecreatefromgif($path);
            case IMAGETYPE_WEBP:
                return @imagecreatefromwebp($path);
            default:
                return false;
        }
    }
}