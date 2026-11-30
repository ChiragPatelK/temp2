<?php
declare(strict_types=1);

namespace App\Services;

/**
 * Pure-PHP ISO/IEC 18004 QR Code SVG Generator (Byte Mode, ECC Level M).
 * Requires zero external extensions (works without php_gd on default XAMPP).
 */
final class QrCodeSvgService
{
    private const VERSION_CAPS_M = [
        1 => 14,
        2 => 26,
        3 => 42,
        4 => 62,
        5 => 84,
        6 => 106,
    ];

    private const EC_BLOCKS_M = [
        // [total_data_codewords, ec_per_block, num_blocks_g1, data_per_g1, num_blocks_g2, data_per_g2]
        1 => [16, 10, 1, 16, 0, 0],
        2 => [28, 16, 1, 28, 0, 0],
        3 => [44, 26, 1, 44, 0, 0],
        4 => [64, 18, 2, 32, 0, 0],
        5 => [86, 24, 2, 43, 0, 0],
        6 => [108, 16, 4, 27, 0, 0],
    ];

    private const ALIGN_POSITIONS = [
        1 => [],
        2 => [6, 18],
        3 => [6, 22],
        4 => [6, 26],
        5 => [6, 30],
        6 => [6, 34],
    ];

    /**
     * Renders a genuinely scannable QR Code SVG for `$payload`.
     */
    public function renderSvg(string $payload, int $size = 140, string $ariaLabel = 'Scannable QR code'): string
    {
        $matrix = $this->encodeMatrix($payload);
        $n = count($matrix);
        $quiet = 4;
        $total = $n + $quiet * 2;

        $paths = [];
        for ($r = 0; $r < $n; $r++) {
            for ($c = 0; $c < $n; $c++) {
                if ($matrix[$r][$c] === 1) {
                    $x = $c + $quiet;
                    $y = $r + $quiet;
                    $paths[] = "M{$x},{$y}h1v1h-1z";
                }
            }
        }

        $d = implode('', $paths);
        $safeLabel = htmlspecialchars($ariaLabel, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        return '<svg xmlns="http://www.w3.org/2000/svg" width="' . $size . '" height="' . $size . '" viewBox="0 0 ' . $total . ' ' . $total . '" shape-rendering="crispEdges" role="img" aria-label="' . $safeLabel . '">'
            . '<rect width="' . $total . '" height="' . $total . '" fill="#FFFFFF"/>'
            . '<path d="' . $d . '" fill="#14201C"/>'
            . '</svg>';
    }

    /**
     * @return array<int, array<int, int>>
     */
    public function encodeMatrix(string $payload): array
    {
        $bytes = array_values(unpack('C*', $payload) ?: []);
        $len = count($bytes);

        $version = 0;
        foreach (self::VERSION_CAPS_M as $v => $cap) {
            if ($len <= $cap) {
                $version = $v;
                break;
            }
        }
        if ($version === 0) {
            throw new \InvalidArgumentException('QR payload exceeds supported length (max 106 bytes).');
        }

        [$totalData, $ecPerBlock, $g1Blocks, $g1Data] = self::EC_BLOCKS_M[$version];

        // Build bit stream: Byte mode (0100) + 8-bit length + data + terminator + padding
        $bits = [];
        $pushBits = static function (int $val, int $count) use (&$bits): void {
            for ($i = $count - 1; $i >= 0; $i--) {
                $bits[] = ($val >> $i) & 1;
            }
        };

        $pushBits(0b0100, 4);
        $pushBits($len, 8);
        foreach ($bytes as $b) {
            $pushBits($b, 8);
        }

        $maxBits = $totalData * 8;
        $termLen = min(4, $maxBits - count($bits));
        for ($i = 0; $i < $termLen; $i++) {
            $bits[] = 0;
        }
        while (count($bits) % 8 !== 0) {
            $bits[] = 0;
        }

        $dataCodewords = [];
        for ($i = 0; $i < count($bits); $i += 8) {
            $byte = 0;
            for ($j = 0; $j < 8; $j++) {
                $byte = ($byte << 1) | $bits[$i + $j];
            }
            $dataCodewords[] = $byte;
        }

        $padBytes = [0xEC, 0x11];
        $padIdx = 0;
        while (count($dataCodewords) < $totalData) {
            $dataCodewords[] = $padBytes[$padIdx % 2];
            $padIdx++;
        }

        // Split into blocks and compute Reed-Solomon EC codewords
        $dataBlocks = [];
        $ecBlocks = [];
        $offset = 0;
        for ($b = 0; $b < $g1Blocks; $b++) {
            $block = array_slice($dataCodewords, $offset, $g1Data);
            $offset += $g1Data;
            $dataBlocks[] = $block;
            $ecBlocks[] = $this->rsCompute($block, $ecPerBlock);
        }

        $interleaved = [];
        for ($i = 0; $i < $g1Data; $i++) {
            for ($b = 0; $b < $g1Blocks; $b++) {
                $interleaved[] = $dataBlocks[$b][$i];
            }
        }
        for ($i = 0; $i < $ecPerBlock; $i++) {
            for ($b = 0; $b < $g1Blocks; $b++) {
                $interleaved[] = $ecBlocks[$b][$i];
            }
        }

        // Build QR grid
        $n = 17 + 4 * $version;
        $grid = array_fill(0, $n, array_fill(0, $n, -1));
        $reserved = array_fill(0, $n, array_fill(0, $n, false));

        $placeFinder = static function (int $top, int $left) use (&$grid, &$reserved, $n): void {
            for ($r = -1; $r <= 7; $r++) {
                for ($c = -1; $c <= 7; $c++) {
                    $rr = $top + $r;
                    $cc = $left + $c;
                    if ($rr < 0 || $rr >= $n || $cc < 0 || $cc >= $n) {
                        continue;
                    }
                    $inOuter = ($r >= 0 && $r <= 6 && $c >= 0 && $c <= 6);
                    $val = 0;
                    if ($inOuter) {
                        if ($r === 0 || $r === 6 || $c === 0 || $c === 6 || ($r >= 2 && $r <= 4 && $c >= 2 && $c <= 4)) {
                            $val = 1;
                        }
                    }
                    $grid[$rr][$cc] = $val;
                    $reserved[$rr][$cc] = true;
                }
            }
        };

        $placeFinder(0, 0);
        $placeFinder(0, $n - 7);
        $placeFinder($n - 7, 0);

        // Timing patterns
        for ($i = 8; $i < $n - 8; $i++) {
            $bit = ($i % 2 === 0) ? 1 : 0;
            $grid[6][$i] = $bit;
            $reserved[6][$i] = true;
            $grid[$i][6] = $bit;
            $reserved[$i][6] = true;
        }

        // Alignment patterns
        $align = self::ALIGN_POSITIONS[$version];
        foreach ($align as $ar) {
            foreach ($align as $ac) {
                if ($reserved[$ar][$ac]) {
                    continue;
                }
                for ($r = -2; $r <= 2; $r++) {
                    for ($c = -2; $c <= 2; $c++) {
                        $val = (abs($r) === 2 || abs($c) === 2 || ($r === 0 && $c === 0)) ? 1 : 0;
                        $grid[$ar + $r][$ac + $c] = $val;
                        $reserved[$ar + $r][$ac + $c] = true;
                    }
                }
            }
        }

        // Dark module
        $grid[4 * $version + 9][8] = 1;
        $reserved[4 * $version + 9][8] = true;

        // Reserve format info cells
        for ($i = 0; $i < 9; $i++) {
            if ($i !== 6) {
                $reserved[8][$i] = true;
                $reserved[$i][8] = true;
            }
        }
        for ($i = 0; $i < 8; $i++) {
            $reserved[8][$n - 1 - $i] = true;
            if ($i < 7) {
                $reserved[$n - 1 - $i][8] = true;
            }
        }

        // Place data bits in zig-zag order
        $allBits = [];
        foreach ($interleaved as $cw) {
            for ($i = 7; $i >= 0; $i--) {
                $allBits[] = ($cw >> $i) & 1;
            }
        }

        $bitIdx = 0;
        $up = true;
        for ($col = $n - 1; $col > 0; $col -= 2) {
            if ($col === 6) {
                $col--;
            }
            for ($step = 0; $step < $n; $step++) {
                $r = $up ? ($n - 1 - $step) : $step;
                for ($dx = 0; $dx < 2; $dx++) {
                    $c = $col - $dx;
                    if (!$reserved[$r][$c]) {
                        $grid[$r][$c] = $bitIdx < count($allBits) ? $allBits[$bitIdx++] : 0;
                    }
                }
            }
            $up = !$up;
        }

        // Evaluate masks 0..7 and pick lowest penalty
        $bestMask = 0;
        $bestScore = PHP_INT_MAX;
        $bestGrid = $grid;

        for ($mask = 0; $mask < 8; $mask++) {
            $candidate = $grid;
            for ($r = 0; $r < $n; $r++) {
                for ($c = 0; $c < $n; $c++) {
                    if (!$reserved[$r][$c] && $this->maskCondition($mask, $r, $c)) {
                        $candidate[$r][$c] ^= 1;
                    }
                }
            }
            $this->applyFormatInfo($candidate, $mask);
            $score = $this->penaltyScore($candidate);
            if ($score < $bestScore) {
                $bestScore = $score;
                $bestMask = $mask;
                $bestGrid = $candidate;
            }
        }

        return $bestGrid;
    }

    private function maskCondition(int $mask, int $r, int $c): bool
    {
        return match ($mask) {
            0 => (($r + $c) % 2) === 0,
            1 => ($r % 2) === 0,
            2 => ($c % 3) === 0,
            3 => (($r + $c) % 3) === 0,
            4 => (((int)floor($r / 2) + (int)floor($c / 3)) % 2) === 0,
            5 => (($r * $c) % 2 + ($r * $c) % 3) === 0,
            6 => (((($r * $c) % 2) + (($r * $c) % 3)) % 2) === 0,
            7 => (((($r + $c) % 2) + (($r * $c) % 3)) % 2) === 0,
            default => false,
        };
    }

    private function applyFormatInfo(array &$grid, int $mask): void
    {
        // ECC M = 00
        $data = (0b00 << 3) | $mask;
        $rem = $data << 10;
        $gen = 0b10100110111;
        for ($i = 14; $i >= 10; $i--) {
            if (($rem & (1 << $i)) !== 0) {
                $rem ^= ($gen << ($i - 10));
            }
        }
        $format = (($data << 10) | $rem) ^ 0b101010000010010;
        $n = count($grid);

        for ($i = 0; $i < 15; $i++) {
            $bit = ($format >> $i) & 1;
            // Horizontal
            if ($i < 6) {
                $grid[8][$n - 1 - $i] = $bit;
            } elseif ($i < 8) {
                $grid[8][$n - 1 - $i] = $bit;
            } elseif ($i === 8) {
                $grid[8][7] = $bit;
            } else {
                $col = 14 - $i;
                if ($col >= 6) {
                    $col--;
                }
                $grid[8][$col] = $bit;
            }

            // Vertical
            if ($i < 6) {
                $grid[$i][8] = $bit;
            } elseif ($i === 6) {
                $grid[7][8] = $bit;
            } elseif ($i === 7) {
                $grid[8][8] = $bit;
            } else {
                $grid[$n - 15 + $i][8] = $bit;
            }
        }
    }

    private function penaltyScore(array $grid): int
    {
        $n = count($grid);
        $score = 0;
        for ($r = 0; $r < $n; $r++) {
            $run = 1;
            for ($c = 1; $c < $n; $c++) {
                if ($grid[$r][$c] === $grid[$r][$c - 1]) {
                    $run++;
                } else {
                    if ($run >= 5) {
                        $score += 3 + ($run - 5);
                    }
                    $run = 1;
                }
            }
            if ($run >= 5) {
                $score += 3 + ($run - 5);
            }
        }
        for ($c = 0; $c < $n; $c++) {
            $run = 1;
            for ($r = 1; $r < $n; $r++) {
                if ($grid[$r][$c] === $grid[$r - 1][$c]) {
                    $run++;
                } else {
                    if ($run >= 5) {
                        $score += 3 + ($run - 5);
                    }
                    $run = 1;
                }
            }
            if ($run >= 5) {
                $score += 3 + ($run - 5);
            }
        }
        return $score;
    }

    /**
     * @param array<int, int> $data
     * @return array<int, int>
     */
    private function rsCompute(array $data, int $ecCount): array
    {
        $exp = array_fill(0, 512, 0);
        $log = array_fill(0, 256, 0);
        $x = 1;
        for ($i = 0; $i < 255; $i++) {
            $exp[$i] = $x;
            $log[$x] = $i;
            $x <<= 1;
            if (($x & 0x100) !== 0) {
                $x ^= 0x11D;
            }
        }
        for ($i = 255; $i < 512; $i++) {
            $exp[$i] = $exp[$i - 255];
        }

        $gfMul = static function (int $a, int $b) use ($exp, $log): int {
            if ($a === 0 || $b === 0) {
                return 0;
            }
            return $exp[$log[$a] + $log[$b]];
        };

        $gen = [1];
        for ($i = 0; $i < $ecCount; $i++) {
            $next = array_fill(0, count($gen) + 1, 0);
            $factor = $exp[$i];
            for ($j = 0; $j < count($gen); $j++) {
                $next[$j] ^= $gen[$j];
                $next[$j + 1] ^= $gfMul($gen[$j], $factor);
            }
            $gen = $next;
        }

        $res = array_merge($data, array_fill(0, $ecCount, 0));
        for ($i = 0; $i < count($data); $i++) {
            $coef = $res[$i];
            if ($coef !== 0) {
                for ($j = 0; $j < count($gen); $j++) {
                    $res[$i + $j] ^= $gfMul($gen[$j], $coef);
                }
            }
        }

        return array_slice($res, count($data));
    }
}
