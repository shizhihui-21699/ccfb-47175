<?php
/**
 * 仿真扫描图生成器
 *
 * 用确定性随机种子生成仿刻本筒子叶 SVG：纸张底色、边栏、版心、鱼尾、
 * 竖排文字，并把破损区域按类型渲染到图上；修复后图以补纸/溜口效果替换破损。
 * 仅用于演示数据，真实使用时由修复师上传扫描件（is_generated=0，不会被覆盖）。
 */
declare(strict_types=1);

final class ScanGenerator
{
    private const W = 900;
    private const H = 1260;

    private const DAMAGE_STYLE = [
        '虫蛀' => ['fill' => '#3b2a1d', 'edge' => '#6b4a2f'],
        '霉斑' => ['fill' => '#5d6b4a', 'edge' => '#7d8a63'],
        '絮化' => ['fill' => '#c9b48f', 'edge' => '#a98f63'],
        '粘连' => ['fill' => '#8a6a45', 'edge' => '#5f4528'],
    ];

    /** 刻本常用字池（仅用于拼出仿真文字列） */
    private const CHAR_POOL = '天地玄黃宇宙洪荒日月盈昃辰宿列張寒來暑往秋收冬藏閏餘成歲律呂調雲騰致雨露結為霜金生麗水玉出崑岡劍號巨闕珠稱夜光果珍李柰菜重芥姜海鹹河淡鱗潛羽翔龍師火帝鳥官人皇始制文字乃服衣裳推位讓國有虞陶唐弔民伐罪周發殷湯坐朝問道垂拱平章愛育黎首臣伏戎羌遐邇壹體率賓歸王鳴鳳在樹白駒食場化被草木賴及萬方';

    public static function width(): int
    {
        return self::W;
    }

    public static function height(): int
    {
        return self::H;
    }

    /** 修复前扫描图 */
    public static function renderBefore(array $leaf, array $book, string $face, array $regions): string
    {
        $seed = self::seed($leaf['id'], $face);
        $rng = self::mulberry32($seed);
        $svg = self::basePage($leaf, $book, $face, $rng);
        foreach ($regions as $r) {
            if ($r['face'] !== $face) {
                continue;
            }
            $svg .= self::damageOverlay($r, $rng);
        }
        return $svg . '</svg>';
    }

    /** 修复后扫描图：破损处替换为补纸、补缀、溜口效果 */
    public static function renderAfter(array $leaf, array $book, string $face, array $regions): string
    {
        $seed = self::seed($leaf['id'], $face);
        $rng = self::mulberry32($seed);
        $svg = self::basePage($leaf, $book, $face, $rng);
        foreach ($regions as $r) {
            if ($r['face'] !== $face) {
                continue;
            }
            $svg .= self::repairPatch($r, $rng);
        }
        return $svg . '</svg>';
    }

    /* ------------------------------------------------------------------ */

    private static function seed(int $leafId, string $face): int
    {
        return $leafId * 100003 + ($face === 'front' ? 17 : 41) + 7;
    }

    private static function mulberry32(int $a): Closure
    {
        // PHP 整数为 64 位，这里显式模拟 JS 的 32 位整数运算（含 >>> 无符号右移）
        $u32 = static fn(int $x): int => $x & 0xFFFFFFFF;
        $signed = static function (int $x): int {
            $x &= 0xFFFFFFFF;
            return $x > 0x7FFFFFFF ? $x - 0x100000000 : $x;
        };
        $ushr = static function (int $x, int $n): int {
            $x &= 0xFFFFFFFF;
            return ($x >> $n) & (0x7FFFFFFF >> ($n - 1));
        };
        $imul = static function (int $a, int $b): int {
            $a &= 0xFFFFFFFF;
            $b &= 0xFFFFFFFF;
            $ah = ($a >> 16) & 0xFFFF;
            $al = $a & 0xFFFF;
            $bh = ($b >> 16) & 0xFFFF;
            $bl = $b & 0xFFFF;
            $lo = $al * $bl;
            $hi = (($lo >> 16) + $ah * $bl + $al * $bh) & 0xFFFF;
            return (($hi << 16) | ($lo & 0xFFFF)) & 0xFFFFFFFF;
        };

        return static function () use (&$a, $u32, $signed, $ushr, $imul): float {
            $a = $signed($u32($a + 0x6D2B79F5));
            $t = $imul($u32($a ^ $ushr($a, 15)), $u32($a | 1));
            $t = $u32($t ^ $a);
            $t = $imul($u32($t ^ $ushr($t, 7)), $u32($t | 61));
            return $u32($t ^ $ushr($t, 14)) / 4294967296;
        };
    }

    private static function basePage(array $leaf, array $book, string $face, Closure $rng): string
    {
        [$w, $h] = [self::W, self::H];
        $title = $book['title'] ?? '古籍';
        $foldLeft = $leaf['fold_edge'] === 'left';

        $s = "<svg xmlns=\"http://www.w3.org/2000/svg\" width=\"{$w}\" height=\"{$h}\" viewBox=\"0 0 {$w} {$h}\">";
        $s .= '<defs>';
        $s .= '<linearGradient id="paper" x1="0" y1="0" x2="1" y2="1">';
        $s .= '<stop offset="0" stop-color="#f2e3c0"/><stop offset="0.55" stop-color="#ecd9ad"/><stop offset="1" stop-color="#e3cb98"/>';
        $s .= '</linearGradient>';
        $s .= '<radialGradient id="aging" cx="0.5" cy="0.5" r="0.75">';
        $s .= '<stop offset="0.6" stop-color="#b99a62" stop-opacity="0"/><stop offset="1" stop-color="#8a6a3a" stop-opacity="0.28"/>';
        $s .= '</radialGradient>';
        $s .= '<filter id="rough"><feTurbulence type="fractalNoise" baseFrequency="0.9" numOctaves="2" result="n"/>'
            . '<feDisplacementMap in="SourceGraphic" in2="n" scale="2.2"/></filter>';
        $s .= '</defs>';
        $s .= "<rect width=\"{$w}\" height=\"{$h}\" fill=\"url(#paper)\"/>";

        // 纸张斑点
        for ($i = 0; $i < 260; $i++) {
            $x = (int) ($rng() * $w);
            $y = (int) ($rng() * $h);
            $r = 0.6 + $rng() * 1.8;
            $op = 0.05 + $rng() * 0.12;
            $s .= "<circle cx=\"{$x}\" cy=\"{$y}\" r=\"" . round($r, 1) . "\" fill=\"#7a5a30\" opacity=\"" . round($op, 2) . "\"/>";
        }

        // 边栏（版框）
        $fx = 70;
        $fy = 90;
        $fw = $w - 140;
        $fh = $h - 180;
        $s .= "<rect x=\"{$fx}\" y=\"{$fy}\" width=\"{$fw}\" height=\"{$fh}\" fill=\"none\" stroke=\"#4a3620\" stroke-width=\"2.4\"/>";
        $s .= "<rect x=\"" . ($fx + 8) . "\" y=\"" . ($fy + 8) . "\" width=\"" . ($fw - 16) . "\" height=\"" . ($fh - 16) . "\" fill=\"none\" stroke=\"#4a3620\" stroke-width=\"1\"/>";

        // 版心（中缝）：鱼尾 + 书名 + 叶号
        $cx = (int) ($w / 2);
        $s .= "<line x1=\"{$cx}\" y1=\"{$fy}\" x2=\"{$cx}\" y2=\"" . ($fy + $fh) . "\" stroke=\"#4a3620\" stroke-width=\"1.2\"/>";
        $s .= self::fishTail($cx, $fy + 60);
        $s .= self::fishTail($cx, $fy + $fh - 60, true);
        $s .= "<text x=\"" . ($cx + 14) . "\" y=\"" . ($h / 2 - 90) . "\" font-size=\"22\" fill=\"#3d2c18\" "
            . "font-family=\"serif\" writing-mode=\"tb\">" . e($title) . "</text>";
        $s .= "<text x=\"" . ($cx - 30) . "\" y=\"" . ($h / 2 + 40) . "\" font-size=\"20\" fill=\"#3d2c18\" font-family=\"serif\">" . (int) $leaf['leaf_no'] . "</text>";

        // 竖排文字列（自右向左）
        $colW = 52;
        $rightEdge = $fx + $fw - 26;
        $leftBound = $fx + 26;
        $top = $fy + 40;
        $bottom = $fy + $fh - 40;
        $chars = preg_split('//u', self::CHAR_POOL, -1, PREG_SPLIT_NO_EMPTY);
        $charCount = count($chars);
        for ($x = $rightEdge; $x > $leftBound; $x -= $colW) {
            if (abs($x - $cx) < 46) {
                continue; // 让出版心
            }
            for ($y = $top; $y < $bottom; $y += 34) {
                $ch = $chars[(int) ($rng() * $charCount)];
                $s .= "<text x=\"{$x}\" y=\"{$y}\" font-size=\"26\" fill=\"#2e2010\" font-family=\"serif\" "
                    . "text-anchor=\"middle\" opacity=\"" . round(0.82 + $rng() * 0.15, 2) . "\">{$ch}</text>";
            }
        }

        // 折边提示：折口一侧加深色折痕
        $foldX = $foldLeft ? 26 : $w - 26;
        $s .= "<line x1=\"{$foldX}\" y1=\"40\" x2=\"{$foldX}\" y2=\"" . ($h - 40) . "\" stroke=\"#6b4f2a\" stroke-width=\"5\" opacity=\"0.35\"/>";
        $faceLabel = $face === 'front' ? '正面' : '反面';
        $s .= "<text x=\"40\" y=\"" . ($h - 24) . "\" font-size=\"18\" fill=\"#8a6a3a\" font-family=\"serif\">{$faceLabel} · 折边" . ($foldLeft ? '在左' : '在右') . "</text>";

        $s .= "<rect width=\"{$w}\" height=\"{$h}\" fill=\"url(#aging)\"/>";
        return $s;
    }

    private static function fishTail(int $cx, int $cy, bool $flip = false): string
    {
        $d = $flip ? 'M{cx},{y} l-16,14 l16,8 l16,-8 z' : 'M{cx},{y} l-16,-14 l16,-8 l16,8 z';
        $path = str_replace(['{cx}', '{y}'], [(string) $cx, (string) $cy], $d);
        return "<path d=\"{$path}\" fill=\"none\" stroke=\"#4a3620\" stroke-width=\"1.6\"/>";
    }

    /** 破损叠加层：按类型绘制不同形态 */
    private static function damageOverlay(array $region, Closure $rng): string
    {
        $pts = self::regionPoints($region);
        $poly = self::toPixelPoints($pts);
        $type = $region['damage_type'];
        $style = self::DAMAGE_STYLE[$type];

        return match ($type) {
            '虫蛀' => self::wormHoles($poly, $style, $rng),
            '霉斑' => self::moldBlotches($poly, $style, $rng),
            '絮化' => self::frayedFibers($poly, $style, $rng),
            '粘连' => self::adhesionBand($poly, $style, $rng),
        };
    }

    /** 虫蛀：区域内若干不规则深褐色蛀洞 */
    private static function wormHoles(array $poly, array $style, Closure $rng): string
    {
        [$cx, $cy, $rx, $ry] = self::bounds($poly);
        $s = '';
        $holes = max(2, (int) (($rx * $ry) / 2600) + 2);
        for ($i = 0; $i < $holes; $i++) {
            $hx = $cx + ($rng() - 0.5) * $rx * 1.4;
            $hy = $cy + ($rng() - 0.5) * $ry * 1.4;
            $hr = 6 + $rng() * 16;
            $points = [];
            for ($k = 0; $k < 9; $k++) {
                $a = deg2rad($k * 40 + $rng() * 18);
                $rr = $hr * (0.7 + $rng() * 0.5);
                $points[] = [round($hx + $rr * cos($a), 1), round($hy + $rr * sin($a), 1)];
            }
            $pStr = self::pointsAttr($points);
            $s .= "<polygon points=\"{$pStr}\" fill=\"{$style['fill']}\" stroke=\"{$style['edge']}\" stroke-width=\"1.4\" opacity=\"0.92\" filter=\"url(#rough)\"/>";
            $s .= "<polygon points=\"{$pStr}\" fill=\"none\" stroke=\"#2a1c10\" stroke-width=\"0.6\" opacity=\"0.5\"/>";
        }
        return $s;
    }

    /** 霉斑：边缘虚化的暗绿色斑片 */
    private static function moldBlotches(array $poly, array $style, Closure $rng): string
    {
        [$cx, $cy, $rx, $ry] = self::bounds($poly);
        $s = '';
        $blotches = max(3, (int) (($rx * $ry) / 4200) + 2);
        for ($i = 0; $i < $blotches; $i++) {
            $bx = $cx + ($rng() - 0.5) * $rx * 1.2;
            $by = $cy + ($rng() - 0.5) * $ry * 1.2;
            $br = 14 + $rng() * 30;
            $s .= "<circle cx=\"" . round($bx, 1) . "\" cy=\"" . round($by, 1) . "\" r=\"" . round($br, 1) . "\" "
                . "fill=\"{$style['fill']}\" opacity=\"0.28\" filter=\"url(#rough)\"/>";
            $s .= "<circle cx=\"" . round($bx, 1) . "\" cy=\"" . round($by, 1) . "\" r=\"" . round($br * 0.55, 1) . "\" "
                . "fill=\"{$style['edge']}\" opacity=\"0.22\"/>";
        }
        return $s;
    }

    /** 絮化：纸面纤维蓬松散解，浅色毛糙纤维丝 */
    private static function frayedFibers(array $poly, array $style, Closure $rng): string
    {
        $pStr = self::pointsAttr($poly);
        $s = "<polygon points=\"{$pStr}\" fill=\"{$style['fill']}\" opacity=\"0.55\" filter=\"url(#rough)\"/>";
        [$cx, $cy, $rx, $ry] = self::bounds($poly);
        $fibers = max(8, (int) (($rx * $ry) / 900));
        for ($i = 0; $i < $fibers; $i++) {
            $x1 = $cx + ($rng() - 0.5) * $rx * 1.6;
            $y1 = $cy + ($rng() - 0.5) * $ry * 1.6;
            $len = 10 + $rng() * 26;
            $a = $rng() * M_PI;
            $x2 = $x1 + $len * cos($a);
            $y2 = $y1 + $len * sin($a);
            $s .= "<line x1=\"" . round($x1, 1) . "\" y1=\"" . round($y1, 1) . "\" x2=\"" . round($x2, 1) . "\" y2=\"" . round($y2, 1) . "\" "
                . "stroke=\"{$style['edge']}\" stroke-width=\"1.1\" opacity=\"0.7\"/>";
        }
        return $s;
    }

    /** 粘连：折口附近纸页粘结形成的深渍带 */
    private static function adhesionBand(array $poly, array $style, Closure $rng): string
    {
        $pStr = self::pointsAttr($poly);
        $s = "<polygon points=\"{$pStr}\" fill=\"{$style['fill']}\" opacity=\"0.6\" filter=\"url(#rough)\"/>";
        $s .= "<polygon points=\"{$pStr}\" fill=\"none\" stroke=\"{$style['edge']}\" stroke-width=\"2\" stroke-dasharray=\"6 5\" opacity=\"0.85\"/>";
        [$cx, $cy, $rx, $ry] = self::bounds($poly);
        for ($i = 0; $i < 6; $i++) {
            $x = $cx + ($rng() - 0.5) * $rx;
            $s .= "<line x1=\"" . round($x, 1) . "\" y1=\"" . round($cy - $ry, 1) . "\" x2=\"" . round($x + 6, 1) . "\" y2=\"" . round($cy + $ry, 1) . "\" "
                . "stroke=\"#3d2a16\" stroke-width=\"1.4\" opacity=\"0.55\"/>";
        }
        return $s;
    }

    /** 修复补缀：补纸贴片 + 帘纹 + 修补缝线；粘连改为溜口 */
    private static function repairPatch(array $region, Closure $rng): string
    {
        $pts = self::regionPoints($region);
        $poly = self::toPixelPoints($pts);
        $pStr = self::pointsAttr($poly);
        [$cx, $cy, $rx, $ry] = self::bounds($poly);
        $type = $region['damage_type'];

        $s = '';
        if ($type === '粘连') {
            // 溜口：折口补窄纸条
            $s .= "<polygon points=\"{$pStr}\" fill=\"#e8d6ac\" opacity=\"0.85\"/>";
            $s .= "<line x1=\"" . round($cx - $rx, 1) . "\" y1=\"" . round($cy - $ry, 1) . "\" x2=\"" . round($cx - $rx, 1) . "\" y2=\"" . round($cy + $ry, 1) . "\" stroke=\"#b0905c\" stroke-width=\"1\" stroke-dasharray=\"4 4\"/>";
            $s .= "<line x1=\"" . round($cx + $rx, 1) . "\" y1=\"" . round($cy - $ry, 1) . "\" x2=\"" . round($cx + $rx, 1) . "\" y2=\"" . round($cy + $ry, 1) . "\" stroke=\"#b0905c\" stroke-width=\"1\" stroke-dasharray=\"4 4\"/>";
            return $s;
        }

        // 补纸：略浅于原纸的贴片，边缘做毛，带细密帘纹
        $s .= "<polygon points=\"{$pStr}\" fill=\"#f0e0bb\" stroke=\"#c2a46e\" stroke-width=\"1.2\" opacity=\"0.95\" filter=\"url(#rough)\"/>";
        for ($x = $cx - $rx; $x <= $cx + $rx; $x += 7) {
            $s .= "<line x1=\"" . round($x, 1) . "\" y1=\"" . round($cy - $ry, 1) . "\" x2=\"" . round($x, 1) . "\" y2=\"" . round($cy + $ry, 1) . "\" stroke=\"#d3ba86\" stroke-width=\"0.5\" opacity=\"0.6\"/>";
        }
        // 补缀缝线（沿边缘点针脚）
        $n = count($poly);
        for ($i = 0; $i < $n; $i++) {
            [$x1, $y1] = $poly[$i];
            [$x2, $y2] = $poly[($i + 1) % $n];
            $dist = hypot($x2 - $x1, $y2 - $y1);
            $steps = max(1, (int) ($dist / 16));
            for ($k = 0; $k < $steps; $k++) {
                if ($k % 2 !== 0) {
                    continue;
                }
                $t = ($k + 0.5) / $steps;
                $sx = $x1 + ($x2 - $x1) * $t;
                $sy = $y1 + ($y2 - $y1) * $t;
                $s .= "<circle cx=\"" . round($sx, 1) . "\" cy=\"" . round($sy, 1) . "\" r=\"1.6\" fill=\"#8a6a3a\" opacity=\"0.8\"/>";
            }
        }
        return $s;
    }

    /* ------------------------------------------------------------------ */

    /** 兼容服务层（points 数组）与数据库行（points_json 字符串）两种来源 */
    private static function regionPoints(array $region): array
    {
        if (isset($region['points']) && is_array($region['points'])) {
            return $region['points'];
        }
        return json_decode((string) ($region['points_json'] ?? '[]'), true, 512, JSON_THROW_ON_ERROR);
    }

    /** @param array<int,array{0:float,1:float}> $pts */
    private static function toPixelPoints(array $pts): array
    {
        return array_map(
            static fn(array $p): array => [round($p[0] * self::W, 1), round($p[1] * self::H, 1)],
            $pts
        );
    }

    /** @param array<int,array{0:float,1:float}> $pts */
    private static function pointsAttr(array $pts): string
    {
        return implode(' ', array_map(static fn(array $p): string => $p[0] . ',' . $p[1], $pts));
    }

    /** @param array<int,array{0:float,1:float}> $poly */
    private static function bounds(array $poly): array
    {
        $xs = array_column($poly, 0);
        $ys = array_column($poly, 1);
        $minX = min($xs);
        $maxX = max($xs);
        $minY = min($ys);
        $maxY = max($ys);
        return [($minX + $maxX) / 2, ($minY + $maxY) / 2, ($maxX - $minX) / 2, ($maxY - $minY) / 2];
    }
}
