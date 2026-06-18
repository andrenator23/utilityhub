<?php
/**
 * ConvertKit - CSV ↔ JSON Converter
 * 
 * Convert CSV data to JSON format and vice versa.
 * No external libraries — pure PHP functions.
 */

class CsvJson extends Converter
{
    public function __construct()
    {
        parent::__construct('csv_json');
    }

    public function getAllowedMimeTypes(): array
    {
        return [
            'text/csv',
            'text/plain',
            'application/json',
            'application/octet-stream', // Some systems report CSV as this
        ];
    }

    public function convert(array $file, array $options = []): array
    {
        $this->ensureDirectories();

        $direction = $options['direction'] ?? 'csv_to_json';

        // Handle text input (pasted content) vs file upload
        $textInput = $options['text_input'] ?? '';
        $inputPath = '';
        $inputSize = 0;
        $inputName = 'input';

        if (!empty($file['tmp_name']) && $file['error'] === UPLOAD_ERR_OK) {
            // File upload
            $validation = $this->validateFile($file);
            if (!$validation['valid']) {
                return ['success' => false, 'error' => $validation['error']];
            }
            $inputPath = $file['tmp_name'];
            $inputSize = $file['size'];
            $inputName = $file['name'];

            // Auto-detect direction from file extension if not specified
            if ($direction === 'auto') {
                $ext = strtolower(pathinfo($inputName, PATHINFO_EXTENSION));
                $direction = ($ext === 'json') ? 'json_to_csv' : 'csv_to_json';
            }
        } elseif (!empty($textInput)) {
            // Text input
            $inputPath = tempnam(sys_get_temp_dir(), 'ck_csv_');
            file_put_contents($inputPath, $textInput);
            $inputSize = strlen($textInput);
            $inputName = 'pasted_input';

            if ($direction === 'auto') {
                // Try to detect
                $trimmed = trim($textInput);
                if ($trimmed[0] === '{' || $trimmed[0] === '[') {
                    $direction = 'json_to_csv';
                } else {
                    $direction = 'csv_to_json';
                }
            }
        } else {
            return ['success' => false, 'error' => 'No input provided. Please upload a file or paste data.'];
        }

        try {
            if ($direction === 'csv_to_json') {
                $result = $this->csvToJson($inputPath, $options);
            } else {
                $result = $this->jsonToCsv($inputPath, $options);
            }

            if (!$result['success']) {
                return $result;
            }

            $outputFilename = $result['output_file'];
            $outputPath = $this->outputDir . '/' . $outputFilename;
            $outputSize = filesize($outputPath);

            $this->logConversion($inputPath, $outputPath, $inputSize, $outputSize, 'success');

            $result['output_size'] = $outputSize;
            $result['input_size'] = $inputSize;

            return $result;
        } catch (\Exception $e) {
            $errorMsg = $e->getMessage();
            $this->logConversion($inputPath, '', $inputSize, 0, 'error', $errorMsg);
            return ['success' => false, 'error' => $errorMsg];
        }
    }

    /**
     * Convert CSV to JSON.
     */
    private function csvToJson(string $inputPath, array $options): array
    {
        $delimiter = $options['delimiter'] ?? ',';
        $hasHeader = !isset($options['has_header']) || (bool)$options['has_header'];
        $prettyPrint = isset($options['pretty_print']);

        $handle = fopen($inputPath, 'r');
        if (!$handle) {
            return ['success' => false, 'error' => 'Failed to read CSV file.'];
        }

        $headers = [];
        $rows = [];
        $lineNum = 0;

        while (($line = fgets($handle)) !== false) {
            $line = trim($line);
            if (empty($line)) continue;

            $values = str_getcsv($line, $delimiter);

            if ($lineNum === 0 && $hasHeader) {
                $headers = $values;
            } elseif ($hasHeader && !empty($headers)) {
                $row = [];
                foreach ($headers as $idx => $header) {
                    $row[$header] = $values[$idx] ?? '';
                }
                $rows[] = $row;
            } else {
                $rows[] = $values;
            }
            $lineNum++;
        }

        fclose($handle);

        if (empty($rows)) {
            return ['success' => false, 'error' => 'No data found in CSV file.'];
        }

        $jsonFlags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;
        if ($prettyPrint) {
            $jsonFlags |= JSON_PRETTY_PRINT;
        }

        $jsonContent = json_encode($rows, $jsonFlags);
        if ($jsonContent === false) {
            return ['success' => false, 'error' => 'JSON encoding failed: ' . json_last_error_msg()];
        }

        $outputFilename = $this->generateOutputFilename('converted_data', 'json');
        $outputPath = $this->outputDir . '/' . $outputFilename;
        file_put_contents($outputPath, $jsonContent);

        return [
            'success' => true,
            'output_file' => $outputFilename,
            'row_count' => count($rows),
            'direction' => 'csv_to_json',
            'output_content' => $jsonContent,
        ];
    }

    /**
     * Convert JSON to CSV.
     */
    private function jsonToCsv(string $inputPath, array $options): array
    {
        $delimiter = $options['delimiter'] ?? ',';
        $enclosure = $options['enclosure'] ?? '"';

        $jsonContent = file_get_contents($inputPath);
        if ($jsonContent === false) {
            return ['success' => false, 'error' => 'Failed to read JSON file.'];
        }

        $data = json_decode($jsonContent, true);
        if ($data === null && json_last_error() !== JSON_ERROR_NONE) {
            return ['success' => false, 'error' => 'Invalid JSON: ' . json_last_error_msg()];
        }

        // Normalize to array of arrays
        if (is_object($data) || (is_array($data) && !empty($data) && !isset($data[0]))) {
            // Single object
            $data = [$data];
        }

        if (!is_array($data) || empty($data)) {
            return ['success' => false, 'error' => 'JSON does not contain an array of objects.'];
        }

        // Collect all unique headers
        $headers = [];
        foreach ($data as $row) {
            if (is_array($row)) {
                foreach ($row as $key => $val) {
                    if (!in_array($key, $headers)) {
                        $headers[] = $key;
                    }
                }
            }
        }

        if (empty($headers)) {
            return ['success' => false, 'error' => 'No data keys found in JSON.'];
        }

        // Build CSV
        $output = '';

        // Write header
        $headerRow = [];
        foreach ($headers as $h) {
            $headerRow[] = $this->escapeCsvField($h, $delimiter, $enclosure);
        }
        $output .= implode($delimiter, $headerRow) . "\n";

        // Write data rows
        foreach ($data as $row) {
            if (!is_array($row)) {
                $row = [$row];
            }
            $csvRow = [];
            foreach ($headers as $h) {
                $val = $row[$h] ?? '';
                if (is_array($val) || is_object($val)) {
                    $val = json_encode($val);
                }
                $csvRow[] = $this->escapeCsvField((string)$val, $delimiter, $enclosure);
            }
            $output .= implode($delimiter, $csvRow) . "\n";
        }

        $outputFilename = $this->generateOutputFilename('converted_data', 'csv');
        $outputPath = $this->outputDir . '/' . $outputFilename;
        file_put_contents($outputPath, $output);

        return [
            'success' => true,
            'output_file' => $outputFilename,
            'row_count' => count($data),
            'direction' => 'json_to_csv',
            'output_content' => $output,
        ];
    }

    /**
     * Escape a CSV field according to RFC 4180.
     */
    private function escapeCsvField(string $value, string $delimiter, string $enclosure): string
    {
        if (
            strpos($value, $delimiter) !== false ||
            strpos($value, $enclosure) !== false ||
            strpos($value, "\n") !== false ||
            strpos($value, "\r") !== false
        ) {
            $value = $enclosure . str_replace($enclosure, $enclosure . $enclosure, $value) . $enclosure;
        }
        return $value;
    }
}