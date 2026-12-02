<?php
/**
 * 几何工具：归一化多边形面积、筒子页正反面镜像
 *
 * 线装书一叶对折为筒子页，正反两面同属一张纸。
 * 无论折边在左还是在右，绕折版轴翻面后，横向坐标做镜像、纵向坐标不变：
 *     x' = 1 - x,  y' = y
 */
declare(strict_types=1);

final class Geometry
{
    /**
     * 归一化多边形面积（鞋带公式），返回 0~1 之间的比例面积
     * @param array<int,array{0:float,1:float}> $points
     */
    public static function polygonAreaRatio(array $points): float
    {
        $n = count($points);
        if ($n < 3) {
            return 0.0;
        }
        $sum = 0.0;
        for ($i = 0; $i < $n; $i++) {
            [$x1, $y1] = $points[$i];
            [$x2, $y2] = $points[($i + 1) % $n];
            $sum += $x1 * $y2 - $x2 * $y1;
        }
        return abs($sum) / 2.0;
    }

    /**
     * 归一化面积 → 实际平方厘米
     */
    public static function ratioToCm2(float $ratio, float $widthCm, float $heightCm): float
    {
        return $ratio * $widthCm * $heightCm;
    }

    /**
     * 筒子页翻面镜像：x -> 1 - x
     * @param array<int,array{0:float,1:float}> $points
     * @return array<int,array{0:float,1:float}>
     */
    public static function mirrorPoints(array $points): array
    {
        return array_map(static fn(array $p): array => [round(1.0 - $p[0], 6), round($p[1], 6)], $points);
    }

    /**
     * 矩形两点 -> 多边形四点（归一化）
     * @return array<int,array{0:float,1:float}>
     */
    public static function rectToPoints(float $x1, float $y1, float $x2, float $y2): array
    {
        $minX = max(0.0, min($x1, $x2));
        $maxX = min(1.0, max($x1, $x2));
        $minY = max(0.0, min($y1, $y2));
        $maxY = min(1.0, max($y1, $y2));
        return [[$minX, $minY], [$maxX, $minY], [$maxX, $maxY], [$minX, $maxY]];
    }

    /**
     * 椭圆外接参数 -> 近似多边形（36 边）
     * @return array<int,array{0:float,1:float}>
     */
    public static function ellipseToPoints(float $cx, float $cy, float $rx, float $ry): array
    {
        $pts = [];
        for ($i = 0; $i < 36; $i++) {
            $a = deg2rad($i * 10);
            $pts[] = [
                round(max(0.0, min(1.0, $cx + $rx * cos($a))), 6),
                round(max(0.0, min(1.0, $cy + $ry * sin($a))), 6),
            ];
        }
        return $pts;
    }

    /**
     * 校验顶点数据合法性
     * @param mixed $points
     * @return array<int,array{0:float,1:float}>
     */
    public static function validatePoints(mixed $points): array
    {
        if (!is_array($points) || count($points) < 3) {
            throw new InvalidArgumentException('破损区域至少需要 3 个顶点');
        }
        $out = [];
        foreach ($points as $p) {
            if (!is_array($p) || count($p) < 2) {
                throw new InvalidArgumentException('顶点格式应为 [x, y]');
            }
            $x = (float)$p[0];
            $y = (float)$p[1];
            if ($x < 0 || $x > 1 || $y < 0 || $y > 1) {
                throw new InvalidArgumentException('顶点坐标必须在 0~1 之间');
            }
            $out[] = [round($x, 6), round($y, 6)];
        }
        return $out;
    }
}
