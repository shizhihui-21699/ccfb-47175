<?php
/**
 * 修复档案服务
 *
 * 完成修复时：
 * 1. 生成正反面“修复后”仿真扫描图（破损区域渲染为补纸/溜口效果）；
 * 2. 写入 repair_records 并把叶状态置为 completed；
 * 3. 前后两版图片逐叶留档，供滑杆对比。
 */
declare(strict_types=1);

final class RepairService
{
    public function __construct(private PDO $db)
    {
    }

    public function getRecord(int $leafId): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT rr.*, u.display_name AS restorer_name
               FROM repair_records rr
               LEFT JOIN users u ON u.id = rr.restorer_id
              WHERE rr.leaf_id = ?'
        );
        $stmt->execute([$leafId]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function complete(int $leafId, array $in, int $restorerId): array
    {
        $leaf = $this->leafWithBook($leafId);
        $regionSvc = new DamageService($this->db);
        $regions = $regionSvc->listForLeaf($leafId);
        if (!$regions) {
            throw new DomainException('该叶尚未标注破损区域，无法完成修复', 409);
        }

        $estimate = (new EstimateService($this->db))->estimate($leafId);
        $actualMin = isset($in['actual_min']) && (float) $in['actual_min'] > 0
            ? round((float) $in['actual_min'], 1) : $estimate['total_minutes'];
        $method = trim((string) ($in['method'] ?? ''));
        $summary = trim((string) ($in['summary'] ?? ''));

        $this->db->beginTransaction();
        try {
            // 生成修复后图像（仅覆盖系统生成图；人工上传图另存为新记录）
            foreach (['front', 'back'] as $face) {
                $svg = ScanGenerator::renderAfter($leaf, $this->bookOf($leaf), $face, $regions);
                $path = $this->afterPath($leafId, $face);
                file_put_contents($path, $svg);
                $this->db->prepare(
                    'INSERT INTO leaf_images(leaf_id, face, file_path, width_px, height_px, dpi, is_generated)
                     VALUES (?,?,?,?,?,?,1)
                     ON CONFLICT(leaf_id, face) DO UPDATE SET
                        file_path = excluded.file_path,
                        width_px = excluded.width_px,
                        height_px = excluded.height_px,
                        dpi = excluded.dpi'
                )->execute([
                    $leafId, $face, $this->relativePath($path),
                    ScanGenerator::width(), ScanGenerator::height(), DEFAULT_DPI,
                ]);
            }

            $record = $this->getRecord($leafId);
            if ($record) {
                $this->db->prepare(
                    'UPDATE repair_records SET estimated_min=?, actual_min=?, method=?, summary=?,
                        restorer_id=?, completed_at=datetime(\'now\',\'localtime\') WHERE leaf_id=?'
                )->execute([$estimate['total_minutes'], $actualMin, $method, $summary, $restorerId, $leafId]);
                $recordId = (int) $record['id'];
            } else {
                $this->db->prepare(
                    'INSERT INTO repair_records(leaf_id, estimated_min, actual_min, method, summary, restorer_id)
                     VALUES (?,?,?,?,?,?)'
                )->execute([$leafId, $estimate['total_minutes'], $actualMin, $method, $summary, $restorerId]);
                $recordId = (int) $this->db->lastInsertId();
            }

            $this->db->prepare("UPDATE leaves SET status = 'completed' WHERE id = ?")->execute([$leafId]);
            $this->db->commit();

            return [
                'record_id' => $recordId,
                'estimated_min' => $estimate['total_minutes'],
                'actual_min' => $actualMin,
            ];
        } catch (Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    /** 重新生成修复前图（标注变化后调用，保持图与区域一致） */
    public function regenerateBeforeImages(int $leafId): void
    {
        $leaf = $this->leafWithBook($leafId);
        $book = $this->bookOf($leaf);
        $regions = (new DamageService($this->db))->listForLeaf($leafId);

        foreach (['front', 'back'] as $face) {
            $stmt = $this->db->prepare(
                'SELECT id, is_generated FROM leaf_images WHERE leaf_id = ? AND face = ?'
            );
            $stmt->execute([$leafId, $face]);
            $img = $stmt->fetch();
            // 人工上传的真实扫描件不覆盖
            if ($img && (int) $img['is_generated'] === 0) {
                continue;
            }
            $svg = ScanGenerator::renderBefore($leaf, $book, $face, $regions);
            $path = SCAN_DIR . '/leaf_' . $leafId . '_' . $face . '_before.svg';
            file_put_contents($path, $svg);
            if (!$img) {
                $this->db->prepare(
                    'INSERT INTO leaf_images(leaf_id, face, file_path, width_px, height_px, dpi, is_generated)
                     VALUES (?,?,?,?,?,?,1)'
                )->execute([
                    $leafId, $face, $this->relativePath($path),
                    ScanGenerator::width(), ScanGenerator::height(), DEFAULT_DPI,
                ]);
            }
        }
    }

    private function afterPath(int $leafId, string $face): string
    {
        return SCAN_DIR . '/leaf_' . $leafId . '_' . $face . '_after.svg';
    }

    private function relativePath(string $abs): string
    {
        return str_replace(DATA_DIR . '/', '', $abs);
    }

    private function leafWithBook(int $leafId): array
    {
        $stmt = $this->db->prepare(
            'SELECT l.*, b.title FROM leaves l JOIN books b ON b.id = l.book_id WHERE l.id = ?'
        );
        $stmt->execute([$leafId]);
        $leaf = $stmt->fetch();
        if (!$leaf) {
            throw new DomainException('书叶不存在', 404);
        }
        return $leaf;
    }

    private function bookOf(array $leaf): array
    {
        $stmt = $this->db->prepare('SELECT * FROM books WHERE id = ?');
        $stmt->execute([$leaf['book_id']]);
        return $stmt->fetch();
    }
}
