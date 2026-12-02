<?php
/**
 * 工时估算服务
 *
 * 按破损类型汇总面积（cm²）× 该类型工时系数（分钟/cm²）。
 * 穿透性破损正反两面是同一张纸上的同一个洞，只计一次（取正面记录）。
 */
declare(strict_types=1);

final class EstimateService
{
    public const DEFAULT_COEFFICIENTS = [
        '虫蛀' => 2.4,   // 洞多且小，需逐洞补缀，单位耗时最高
        '霉斑' => 1.1,   // 去污、固色
        '絮化' => 1.8,   // 纤维加固、托裱
        '粘连' => 1.5,   // 揭粘、溜口
    ];

    public function __construct(private PDO $db)
    {
    }

    /** @return array<string,float> */
    public function coefficients(): array
    {
        $rows = $this->db->query('SELECT damage_type, minutes_per_cm2 FROM work_coefficients')->fetchAll();
        $map = array_column($rows, 'minutes_per_cm2', 'damage_type');
        $out = [];
        foreach (DamageService::TYPES as $t) {
            $out[$t] = isset($map[$t]) ? (float) $map[$t] : self::DEFAULT_COEFFICIENTS[$t];
        }
        return $out;
    }

    /** @param array<string,float> $values */
    public function updateCoefficients(array $values): void
    {
        $stmt = $this->db->prepare(
            'INSERT INTO work_coefficients(damage_type, minutes_per_cm2, updated_at)
             VALUES (?,?,datetime(\'now\',\'localtime\'))
             ON CONFLICT(damage_type) DO UPDATE SET minutes_per_cm2 = excluded.minutes_per_cm2,
                    updated_at = datetime(\'now\',\'localtime\')'
        );
        foreach (DamageService::TYPES as $t) {
            if (!isset($values[$t]) || (float) $values[$t] <= 0) {
                throw new InvalidArgumentException("{$t} 的工时系数必须为正数");
            }
            $stmt->execute([$t, round((float) $values[$t], 3)]);
        }
    }

    /**
     * 估算一叶的修复工时
     * @return array{
     *   by_type:array<string,array{area_cm2:float,minutes:float,count:int}>,
     *   total_area_cm2:float,total_minutes:float,total_hours:float
     * }
     */
    public function estimate(int $leafId): array
    {
        $coef = $this->coefficients();
        // 穿透对只计一次：pair_id 非空时只统计正面（front）那一条
        $rows = $this->db->prepare(
            "SELECT damage_type, face, area_cm2, is_through
               FROM damage_regions
              WHERE leaf_id = ?
                AND (pair_id IS NULL OR face = 'front')"
        );
        $rows->execute([$leafId]);

        $byType = [];
        foreach (DamageService::TYPES as $t) {
            $byType[$t] = ['area_cm2' => 0.0, 'minutes' => 0.0, 'count' => 0];
        }
        $totalArea = 0.0;
        $totalMinutes = 0.0;
        foreach ($rows->fetchAll() as $r) {
            $t = $r['damage_type'];
            $area = (float) $r['area_cm2'];
            $minutes = $area * $coef[$t];
            $byType[$t]['area_cm2'] = round($byType[$t]['area_cm2'] + $area, 3);
            $byType[$t]['minutes'] = round($byType[$t]['minutes'] + $minutes, 1);
            $byType[$t]['count']++;
            $totalArea += $area;
            $totalMinutes += $minutes;
        }
        return [
            'by_type' => $byType,
            'total_area_cm2' => round($totalArea, 3),
            'total_minutes' => round($totalMinutes, 1),
            'total_hours' => round($totalMinutes / 60.0, 2),
        ];
    }
}
