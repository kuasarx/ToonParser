<?php
/**
* phpScan
*
* A lightweight, human-readable data serialization format and parser for PHP.
* @package ToonParser
* @category    Library
* @version     1.0.0
* @link        @link https://github.com/kuasarx/ToonParser
* @license     MIT License
*
* 
* -----------------------------------------------------------------------
* 
* Developer: Juan Camacho
* Email: kuasarx@gmail.com
* 
* -----------------------------------------------------------------------
*/
declare(strict_types=1);

class ToonParser
{
    /**
     * Encodes a PHP associative array into a TOON string.
     */
    public function encode(array $data): string
    {
        return rtrim($this->encodeData($data));
    }

    /**
     * Decodes a TOON string into a PHP associative array.
     */
    public function decode(string $toonString): array
    {
        $lines = explode("\n", str_replace("\r", '', $toonString));
        return $this->decodeLines($lines);
    }

    /**
     * Recursively encodes an array into TOON format using indentation.
     */
    private function encodeData(array $data, int $indent = 0): string
    {
        $output = '';
        $indentStr = str_repeat('  ', $indent);

        foreach ($data as $key => $value) {
            if (is_array($value)) {
                if ($this->isList($value)) {
                    // List
                    $output .= "{$indentStr}{$key}[" . count($value) . "]:\n";
                    foreach ($value as $item) {
                        $output .= "{$indentStr}  - ";
                        if (is_array($item)) {
                            $output .= "\n" . $this->encodeData($item, $indent + 2);
                        } else {
                            $output .= $this->encodePrimitive($item) . "\n";
                        }
                    }
                } elseif ($this->isTabular($value)) {
                    // Table-like structured array
                    $headers = array_keys($value[0]);
                    $output .= "{$indentStr}{$key}[" . count($value) . "]{" . implode(',', $headers) . "}:\n";
                    foreach ($value as $row) {
                        $cells = array_map([$this, 'encodePrimitive'], $row);
                        $output .= $indentStr . '  ' . implode(',', $cells) . "\n";
                    }
                } else {
                    // Nested object
                    $output .= "{$indentStr}{$key}:\n";
                    $output .= $this->encodeData($value, $indent + 1);
                }
            } else {
                // Primitive value
                $output .= "{$indentStr}{$key}: {$this->encodePrimitive($value)}\n";
            }
        }

        return $output;
    }

    /**
     * Recursively decodes a list of TOON lines respecting indentation.
     */
    private function decodeLines(array &$lines): array
    {
        $result = [];
        $baseIndent = null;

        while (!empty($lines)) {
            $raw = $lines[0];
            $trimmed = ltrim($raw);
            $indent = strlen($raw) - strlen($trimmed);

            if ($baseIndent === null) {
                $baseIndent = $indent;
            }

            if ($indent < $baseIndent) {
                break;
            }
            if ($indent > $baseIndent) {
                break; // handled by recursion
            }

            array_shift($lines);
            $line = $trimmed;

            // Tabular array
            if (preg_match('/^([\w.\-]+)\[(\d+)\]\{([^}]*)\}:$/', $line, $m)) {
                $key = $m[1];
                $count = (int)$m[2];
                $headers = explode(',', $m[3]);

                $result[$key] = [];
                for ($i = 0; $i < $count; $i++) {
                    $row = str_getcsv(trim(array_shift($lines)));
                    $decoded = array_map([$this, 'decodePrimitive'], $row);
                    $result[$key][] = array_combine($headers, $decoded);
                }
                continue;
            }

            // List
            if (preg_match('/^([\w.\-]+)\[(\d+)\]:$/', $line, $m)) {
                $key = $m[1];
                $count = (int)$m[2];
                $list = [];

                for ($i = 0; $i < $count; $i++) {
                    $next = ltrim($lines[0] ?? '');
                    if (!str_starts_with($next, '-')) {
                        break;
                    }
                    $itemLine = trim(array_shift($lines));
                    $afterDash = trim(substr($itemLine, 1));

                    if ($afterDash === '') {
                        // Nested object inside list
                        $list[] = $this->decodeLines($lines);
                    } else {
                        // Primitive list item
                        $list[] = $this->decodePrimitive($afterDash);
                    }
                }

                $result[$key] = $list;
                continue;
            }

            // Nested object
            if (preg_match('/^([\w.\-]+):$/', $line, $m)) {
                $result[$m[1]] = $this->decodeLines($lines);
                continue;
            }

            // Primitive key-value pair
            if (preg_match('/^([\w.\-]+):\s*(.*)$/', $line, $m)) {
                $result[$m[1]] = $this->decodePrimitive($m[2]);
                continue;
            }
        }

        return $result;
    }

    /**
     * Encodes a primitive value (string, int, float, bool, null) into TOON.
     */
    private function encodePrimitive(mixed $value): string
    {
        return match (true) {
            is_string($value) =>
                preg_match('/[ ,:{}\[\]\n\t]/', $value)
                    ? '"' . str_replace('"', '""', $value) . '"'
                    : $value,
            is_bool($value) => $value ? 'true' : 'false',
            is_null($value) => 'null',
            default => (string)$value,
        };
    }

    /**
     * Decodes a primitive TOON value into PHP type.
     */
    private function decodePrimitive(string $value): mixed
    {
        return match (true) {
            $value === 'true' => true,
            $value === 'false' => false,
            $value === 'null' => null,
            is_numeric($value) => str_contains($value, '.') ? (float)$value : (int)$value,
            str_starts_with($value, '"') && str_ends_with($value, '"') =>
                str_replace('""', '"', substr($value, 1, -1)),
            default => $value,
        };
    }

    /**
     * Checks whether an array is a sequential list.
     */
    private function isList(array $a): bool
    {
        return $a === [] || array_keys($a) === range(0, count($a) - 1);
    }

    /**
     * Checks whether an array is table-like (list of associative arrays with same keys).
     */
    private function isTabular(array $a): bool
    {
        if (!$this->isList($a) || empty($a) || !is_array($a[0])) {
            return false;
        }

        $keys = array_keys($a[0]);
        if ($this->isList($a[0])) {
            return false;
        }

        foreach ($a as $row) {
            if (!is_array($row) || array_keys($row) !== $keys) {
                return false;
            }
            foreach ($row as $cell) {
                if (is_array($cell)) {
                    return false;
                }
            }
        }

        return true;
    }
}

/**
 * Converts JSON to TOON format.
 */
function jsonToToon(string $json): string
{
    return (new ToonParser())->encode(json_decode($json, true));
}

/**
 * Converts TOON format back to JSON.
 */
function toonToJson(string $toon): string
{
    return json_encode((new ToonParser())->decode($toon), JSON_PRETTY_PRINT);
}
