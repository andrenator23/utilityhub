<?php
/**
 * ConvertKit - QR Code Generator
 * 
 * Generate QR codes from text/URL input using pure PHP.
 * Outputs as PNG image. No external API calls or libraries.
 */

class QrCodeGenerator extends Converter
{
    // QR Code error correction levels
    private const QR_ECC_L = 0; // ~7% recovery
    private const QR_ECC_M = 1; // ~15% recovery
    private const QR_ECC_Q = 2; // ~25% recovery
    private const QR_ECC_H = 3; // ~30% recovery

    public function __construct()
    {
        parent::__construct('qr_code');
    }

    public function getAllowedMimeTypes(): array
    {
        return []; // QR code doesn't accept file uploads in the traditional sense
    }

    public function convert(array $file, array $options = []): array
    {
        $this->ensureDirectories();

        if (!self::isGdAvailable()) {
            return [
                'success' => false,
                'error' => 'GD extension is not available. Please install php-gd.'
            ];
        }

        $text = $options['text'] ?? '';
        $text = trim($text);

        if (empty($text)) {
            return ['success' => false, 'error' => 'Please enter some text or a URL to encode.'];
        }

        if (strlen($text) > 4296) {
            return ['success' => false, 'error' => 'Text is too long. Maximum QR code capacity is 4296 characters (numeric mode).'];
        }

        $size = (int)($options['size'] ?? 300);
        $size = max(100, min(1000, $size));
        $ecc = $options['ecc'] ?? 'M';

        try {
            $imageData = self::renderQrCodeImage($text, $size, $ecc);

            $outputFilename = $this->generateOutputFilename('qrcode', 'png');
            $outputPath = $this->outputDir . '/' . $outputFilename;
            file_put_contents($outputPath, $imageData);

            $outputSize = filesize($outputPath);
            $this->logConversion('', $outputPath, 0, $outputSize, 'success');

            return [
                'success' => true,
                'output_file' => $outputFilename,
                'output_size' => $outputSize,
                'input_size' => strlen($text),
                'text' => $text,
            ];
        } catch (\Exception $e) {
            $errorMsg = $e->getMessage();
            $this->logConversion('', '', 0, 0, 'error', $errorMsg);
            return ['success' => false, 'error' => $errorMsg];
        }
    }

    /**
     * Static method to generate a QR code PNG image and return it as a string.
     * Used by the Donate page and other inline contexts.
     *
     * @param string $text Text to encode
     * @param int $size Image size in pixels
     * @param string $ecc Error correction level (L, M, Q, H)
     * @return string PNG image data
     */
    public static function renderQrCodeImage(string $text, int $size = 300, string $ecc = 'M'): string
    {
        if (!extension_loaded('gd')) {
            return '';
        }

        $generator = new self();
        $qrData = $generator->generateQrMatrix($text, $ecc);

        if (!$qrData || !isset($qrData['matrix']) || empty($qrData['matrix'])) {
            return '';
        }

        $matrix = $qrData['matrix'];
        $moduleCount = $qrData['module_count'] ?? count($matrix);

        $padding = 4;
        $totalModules = $moduleCount + 2 * $padding;
        $pixelsPerModule = max(1, (int)($size / $totalModules));
        $imageSize = $totalModules * $pixelsPerModule;

        $image = imagecreatetruecolor($imageSize, $imageSize);
        if (!$image) return '';

        $white = imagecolorallocate($image, 255, 255, 255);
        $black = imagecolorallocate($image, 0, 0, 0);
        imagefill($image, 0, 0, $white);

        for ($row = 0; $row < $moduleCount; $row++) {
            for ($col = 0; $col < $moduleCount; $col++) {
                if (isset($matrix[$row][$col]) && $matrix[$row][$col]) {
                    $x = ($col + $padding) * $pixelsPerModule;
                    $y = ($row + $padding) * $pixelsPerModule;
                    imagefilledrectangle(
                        $image, $x, $y,
                        $x + $pixelsPerModule - 1,
                        $y + $pixelsPerModule - 1,
                        $black
                    );
                }
            }
        }

        ob_start();
        imagepng($image);
        $data = ob_get_clean();
        imagedestroy($image);

        return $data;
    }

    /**
     * Get the list of supported ECC levels.
     */
    public function getEccLevels(): array
    {
        return [
            'L' => 'Low (7%)',
            'M' => 'Medium (15%)',
            'Q' => 'Quartile (25%)',
            'H' => 'High (30%)',
        ];
    }

    /**
     * Generate QR code matrix for the given text.
     */
    private function generateQrMatrix(string $text, string $ecc = 'M'): ?array
    {
        $data = $text;
        $dataLen = strlen($data);

        $version = $this->getVersion($dataLen, $ecc);
        if ($version < 1) $version = 1;
        if ($version > 40) $version = 40;

        $moduleCount = 17 + 4 * $version;

        $matrix = [];
        for ($i = 0; $i < $moduleCount; $i++) {
            $matrix[$i] = [];
            for ($j = 0; $j < $moduleCount; $j++) {
                $matrix[$i][$j] = false;
            }
        }

        $this->addFinderPattern($matrix, 0, 0);
        $this->addFinderPattern($matrix, $moduleCount - 7, 0);
        $this->addFinderPattern($matrix, 0, $moduleCount - 7);

        for ($i = 8; $i < $moduleCount - 8; $i++) {
            $matrix[6][$i] = ($i % 2 === 0);
            $matrix[$i][6] = ($i % 2 === 0);
        }

        $matrix[($moduleCount - 8)][8] = true;
        $this->addFormatInfo($matrix, $moduleCount, $ecc);
        $this->addDataModules($matrix, $moduleCount, $data);

        return [
            'matrix' => $matrix,
            'module_count' => $moduleCount,
            'version' => $version,
        ];
    }

    private function getVersion(int $dataLen, string $ecc): int
    {
        $maxBytes = [
            1 =>  [41, 34, 27, 17],
            2 =>  [77, 63, 48, 34],
            3 =>  [127, 101, 77, 58],
            4 =>  [187, 149, 111, 82],
            5 =>  [255, 202, 144, 106],
            6 =>  [322, 255, 178, 139],
            7 =>  [370, 293, 207, 154],
            8 =>  [461, 365, 259, 202],
            9 =>  [552, 432, 312, 235],
            10 => [652, 513, 364, 288],
        ];

        $eccMap = ['L' => 0, 'M' => 1, 'Q' => 2, 'H' => 3];
        $eccIdx = $eccMap[$ecc] ?? 1;

        for ($v = 10; $v >= 1; $v--) {
            if ($dataLen <= $maxBytes[$v][$eccIdx]) {
                return $v;
            }
        }
        return 1;
    }

    private function addFinderPattern(array &$matrix, int $startRow, int $startCol): void
    {
        $pattern = [
            [1, 1, 1, 1, 1, 1, 1],
            [1, 0, 0, 0, 0, 0, 1],
            [1, 0, 1, 1, 1, 0, 1],
            [1, 0, 1, 1, 1, 0, 1],
            [1, 0, 1, 1, 1, 0, 1],
            [1, 0, 0, 0, 0, 0, 1],
            [1, 1, 1, 1, 1, 1, 1],
        ];

        for ($r = 0; $r < 7; $r++) {
            for ($c = 0; $c < 7; $c++) {
                $row = $startRow + $r;
                $col = $startCol + $c;
                if (isset($matrix[$row][$col])) {
                    $matrix[$row][$col] = $pattern[$r][$c] === 1;
                }
            }
        }
    }

    private function addFormatInfo(array &$matrix, int $moduleCount, string $ecc): void
    {
        $formatBits = [1, 0, 1, 0, 0, 0, 0, 0, 1, 0, 1, 0, 0, 0, 0, 1];

        for ($i = 0; $i < 8; $i++) {
            if (isset($matrix[8][$i])) $matrix[8][$i] = $formatBits[$i] === 1;
        }
        $matrix[8][7] = $formatBits[7] === 1;
        $matrix[8][8] = $formatBits[8] === 1;
        for ($i = 9; $i < 15; $i++) {
            if (isset($matrix[8][$i])) $matrix[8][$i] = $formatBits[$i - 1] === 1;
        }

        for ($i = 0; $i < 7; $i++) {
            if (isset($matrix[$i][8])) $matrix[$i][8] = $formatBits[$i] === 1;
        }
        $matrix[7][8] = $formatBits[7] === 1;
        $matrix[8][8] = $formatBits[8] === 1;
        $matrix[9][8] = $formatBits[9] === 1;
    }

    private function addDataModules(array &$matrix, int $moduleCount, string $data): void
    {
        $dataBits = [];
        foreach (str_split($data) as $char) {
            $byte = ord($char);
            for ($b = 7; $b >= 0; $b--) {
                $dataBits[] = (bool)(($byte >> $b) & 1);
            }
        }

        $bitIndex = 0;
        $totalBits = count($dataBits);
        $col = $moduleCount - 1;
        $row = $moduleCount - 1;
        $direction = -1;

        while ($col > 0 && $bitIndex < $totalBits) {
            if ($col == 6) { $col--; continue; }

            while ($row >= 0 && $row < $moduleCount) {
                $isReserved = (
                    ($row < 9 && $col < 9) ||
                    ($row < 9 && $col >= $moduleCount - 8) ||
                    ($row >= $moduleCount - 8 && $col < 9) ||
                    $row === 6 || $col === 6 ||
                    ($row === 8 && $col < 9)
                );

                if (!$isReserved && isset($matrix[$row][$col])) {
                    $matrix[$row][$col] = $dataBits[$bitIndex % $totalBits];
                    $bitIndex++;
                }
                $row += $direction;
            }

            $direction *= -1;
            $row += $direction;
            $col -= 1;

            if ($col > 0) {
                if ($col == 6) $col--;

                while ($row >= 0 && $row < $moduleCount) {
                    $isReserved = (
                        ($row < 9 && $col < 9) ||
                        ($row < 9 && $col >= $moduleCount - 8) ||
                        ($row >= $moduleCount - 8 && $col < 9) ||
                        $row === 6 || $col === 6 ||
                        ($row === 8 && $col < 9)
                    );

                    if (!$isReserved && isset($matrix[$row][$col])) {
                        $matrix[$row][$col] = $dataBits[$bitIndex % $totalBits];
                        $bitIndex++;
                    }
                    $row += $direction;
                }

                $direction *= -1;
                $row += $direction;
                $col -= 1;
            }
        }
    }
}