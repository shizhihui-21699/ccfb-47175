<?php
/**
 * 破损区域服务
 *
 * 穿透性破损（如贯穿虫蛀）在同一物理纸张的正反两面成对存在：
 * 保存正面区域时，自动在反面生成镜像区域（x' = 1-x），二者 pair_id 互链；
 * 编辑/删除任一侧时同步另一侧，保证筒子页两面破损对应关系不被破坏。
 */
declare(strict_types=1);

final class DamageService
{
    public const TYPES = ['虫蛀', '霉斑', '絮化', '粘连'];

    public function __construct(private PDO $db)
    {
    }

    /** 列出一叶的全部破损区域（两面），按面分组 */
    public function listForLeaf(int $leafId): array
    {
        $stmt = $this->db->prepare(
            'SELECT r.*, u.display_name AS creator
               FROM damage_regions r
               LEFT JOIN users u ON u.id = r.created_by
              WHERE r.leaf_id = ?
              ORDER BY r.face, r.id'
        );
        $stmt->execute([$leafId]);
        $rows = $stmt->fetchAll();
        foreach ($rows as &$r) {
            $r['points'] = json_decode($r['points_json'], true, 512, JSON_THROW_ON_ERROR);
            unset($r['points_json']);
            $r['is_through'] = (int) $r['is_through'] === 1;
        }
        return $rows;
    }

    /**
     * 新建破损区域
     * @return array{id:int,pair_id:?int}
     */
    public function create(int $leafId, array $in, int $userId): array
    {
        $this->assertLeafExists($leafId);
        $face = in_array($in['face'] ?? '', ['front', 'back'], true) ? $in['face'] : null;
        $type = in_array($in['damage_type'] ?? '', self::TYPES, true) ? $in['damage_type'] : null;
        if ($face === null || $type === null) {
            throw new InvalidArgumentException('破损面或破损类型不合法');
        }
        $shapeKind = in_array($in['shape_kind'] ?? 'polygon', ['polygon', 'rect', 'ellipse'], true)
            ? $in['shape_kind'] : 'polygon';
        $points = Geometry::validatePoints($in['points'] ?? null);
        $isThrough = !empty($in['is_through']);
        $note = trim((string) ($in['note'] ?? ''));

        [$widthCm, $heightCm] = $this->leafPhysicalSize($leafId);
        $areaCm2 = round(Geometry::ratioToCm2(Geometry::polygonAreaRatio($points), $widthCm, $heightCm), 3);

        $this->db->beginTransaction();
        try {
            $id = $this->insertRegion($leafId, $face, $type, $shapeKind, $points, $areaCm2, 0, null, $note, $userId);

            $pairId = null;
            if ($isThrough) {
                $otherFace = $face === 'front' ? 'back' : 'front';
                $mirrored = Geometry::mirrorPoints($points);
                $pairId = $this->insertRegion(
                    $leafId, $otherFace, $type, $shapeKind, $mirrored, $areaCm2, 1, $id, $note, $userId
                );
                $this->db->prepare('UPDATE damage_regions SET pair_id = ?, is_through = 1 WHERE id = ?')
                    ->execute([$pairId, $id]);
            }

            $this->refreshLeafStatus($leafId);
            $this->db->commit();
            return ['id' => $id, 'pair_id' => $pairId];
        } catch (Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    /** 编辑区域；穿透对会同步几何形状、类型与备注 */
    public function update(int $regionId, array $in, int $userId): void
    {
        $region = $this->getRegion($regionId);
        $points = array_key_exists('points', $in) ? Geometry::validatePoints($in['points']) : null;
        $type = array_key_exists('damage_type', $in)
            ? (in_array($in['damage_type'], self::TYPES, true) ? $in['damage_type'] : null)
            : null;
        if (array_key_exists('damage_type', $in) && $type === null) {
            throw new InvalidArgumentException('破损类型不合法');
        }
        $note = array_key_exists('note', $in) ? trim((string) $in['note']) : null;

        [$widthCm, $heightCm] = $this->leafPhysicalSize((int) $region['leaf_id']);

        $this->db->beginTransaction();
        try {
            $this->applyUpdate($region, $points, $type, $note, $widthCm, $heightCm);
            if (!empty($region['pair_id'])) {
                $pair = $this->getRegion((int) $region['pair_id']);
                $mirrored = $points !== null ? Geometry::mirrorPoints($points) : null;
                $this->applyUpdate($pair, $mirrored, $type, $note, $widthCm, $heightCm);
            }
            $this->db->commit();
        } catch (Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    /** 删除区域；穿透对同时删除另一面镜像区域 */
    public function delete(int $regionId): void
    {
        $region = $this->getRegion($regionId);
        $this->db->beginTransaction();
        try {
            if (!empty($region['pair_id'])) {
                $this->db->prepare('DELETE FROM damage_regions WHERE id = ? OR pair_id = ?')
                    ->execute([$regionId, $regionId]);
            } else {
                $this->db->prepare('DELETE FROM damage_regions WHERE id = ?')->execute([$regionId]);
            }
            $this->refreshLeafStatus((int) $region['leaf_id']);
            $this->db->commit();
        } catch (Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    /* ------------------------------------------------------------------ */

    private function applyUpdate(array $region, ?array $points, ?string $type, ?string $note, float $wCm, float $hCm): void
    {
        $sets = [];
        $params = [];
        if ($points !== null) {
            $area = round(Geometry::ratioToCm2(Geometry::polygonAreaRatio($points), $wCm, $hCm), 3);
            $sets[] = 'points_json = ?';
            $params[] = json_encode($points, JSON_UNESCAPED_UNICODE);
            $sets[] = 'area_cm2 = ?';
            $params[] = $area;
        }
        if ($type !== null) {
            $sets[] = 'damage_type = ?';
            $params[] = $type;
        }
        if ($note !== null) {
            $sets[] = 'note = ?';
            $params[] = $note;
        }
        if (!$sets) {
            return;
        }
        $params[] = $region['id'];
        $this->db->prepare('UPDATE damage_regions SET ' . implode(', ', $sets) . ' WHERE id = ?')->execute($params);
    }

    private function insertRegion(
        int $leafId, string $face, string $type, string $shapeKind,
        array $points, float $areaCm2, int $isThrough, ?int $pairId, string $note, int $userId
    ): int {
        $stmt = $this->db->prepare(
            'INSERT INTO damage_regions
                (leaf_id, face, damage_type, shape_kind, points_json, area_cm2, is_through, pair_id, note, created_by)
             VALUES (?,?,?,?,?,?,?,?,?,?)'
        );
        $stmt->execute([
            $leafId, $face, $type, $shapeKind,
            json_encode($points, JSON_UNESCAPED_UNICODE),
            $areaCm2, $isThrough, $pairId, $note, $userId,
        ]);
        return (int) $this->db->lastInsertId();
    }

    private function getRegion(int $id): array
    {
        $stmt = $this->db->prepare('SELECT * FROM damage_regions WHERE id = ?');
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        if (!$row) {
            throw new DomainException('破损区域不存在', 404);
        }
        return $row;
    }

    private function assertLeafExists(int $leafId): void
    {
        $stmt = $this->db->prepare('SELECT id FROM leaves WHERE id = ?');
        $stmt->execute([$leafId]);
        if (!$stmt->fetch()) {
            throw new DomainException('书叶不存在', 404);
        }
    }

    /** @return array{0:float,1:float} */
    private function leafPhysicalSize(int $leafId): array
    {
        $stmt = $this->db->prepare(
            'SELECT i.width_px, i.height_px, i.dpi
               FROM leaf_images i WHERE i.leaf_id = ? AND i.face = "front" LIMIT 1'
        );
        $stmt->execute([$leafId]);
        $img = $stmt->fetch();
        if (!$img) {
            return [DEFAULT_PAGE_WIDTH_CM, DEFAULT_PAGE_HEIGHT_CM];
        }
        $wCm = $img['width_px'] / (float) $img['dpi'] * 2.54;
        $hCm = $img['height_px'] / (float) $img['dpi'] * 2.54;
        return [round($wCm, 2), round($hCm, 2)];
    }

    /**
     * 叶状态流转：
     * 有区域 → annotated；已开始修复（有领用/档案）则保持 in_repair / completed
     */
    private function refreshLeafStatus(int $leafId): void
    {
        $stmt = $this->db->prepare('SELECT status FROM leaves WHERE id = ?');
        $stmt->execute([$leafId]);
        $status = $stmt->fetchColumn();
        if (in_array($status, ['in_repair', 'completed'], true)) {
            return;
        }
        $count = $this->db->prepare('SELECT COUNT(*) FROM damage_regions WHERE leaf_id = ?');
        $count->execute([$leafId]);
        $newStatus = ((int) $count->fetchColumn()) > 0 ? 'annotated' : 'pending';
        $this->db->prepare('UPDATE leaves SET status = ? WHERE id = ?')->execute([$newStatus, $leafId]);
    }
}
