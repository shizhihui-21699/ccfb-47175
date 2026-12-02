<?php
/**
 * 纸库服务
 *
 * 补纸匹配：从帘纹间距、厚度、颜色三个维度与目标纸张比对，
 * 各维归一化后加权求和，分数越低越相近（0 = 完全一致）。
 * 领用：单事务内完成库存校验、扣减、台账写入、领用单写入，库存不足即回滚。
 */
declare(strict_types=1);

final class PaperService
{
    public function __construct(private PDO $db)
    {
    }

    /** @return array<int,array<string,mixed>> */
    public function all(): array
    {
        return $this->db->query(
            'SELECT * FROM papers ORDER BY paper_code'
        )->fetchAll();
    }

    public function find(int $id): array
    {
        $stmt = $this->db->prepare('SELECT * FROM papers WHERE id = ?');
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        if (!$row) {
            throw new DomainException('纸张不存在', 404);
        }
        return $row;
    }

    public function create(array $in): int
    {
        $this->validatePaperInput($in);
        $stmt = $this->db->prepare(
            'INSERT INTO papers
                (paper_code, name, origin, screen_spacing_mm, thickness_um,
                 color_r, color_g, color_b, stock_sheets, sheet_size_cm, remark)
             VALUES (?,?,?,?,?,?,?,?,?,?,?)'
        );
        $stmt->execute([
            trim((string) $in['paper_code']),
            trim((string) $in['name']),
            trim((string) ($in['origin'] ?? '')),
            round((float) $in['screen_spacing_mm'], 3),
            round((float) $in['thickness_um'], 2),
            (int) $in['color_r'], (int) $in['color_g'], (int) $in['color_b'],
            max(0, (int) $in['stock_sheets']),
            trim((string) ($in['sheet_size_cm'] ?? '')),
            trim((string) ($in['remark'] ?? '')),
        ]);
        $id = (int) $this->db->lastInsertId();
        if ((int) $in['stock_sheets'] > 0) {
            $this->writeLedger($id, (int) $in['stock_sheets'], (int) $in['stock_sheets'], '入库', null, null, null);
        }
        return $id;
    }

    /**
     * 补纸匹配
     * 目标参数可为某张纸（找替纸）或直接给三维参数
     * @return array<int,array<string,mixed>> 按匹配分升序
     */
    public function suggest(float $screenMm, float $thicknessUm, int $r, int $g, int $b, ?int $excludeId = null): array
    {
        $papers = $this->all();
        $out = [];
        foreach ($papers as $p) {
            if ($excludeId !== null && (int) $p['id'] === $excludeId) {
                continue;
            }
            $deltas = $this->deltas($p, $screenMm, $thicknessUm, $r, $g, $b);
            $score = $deltas['score'];
            $p['match_score'] = round($score, 4);
            $p['match_level'] = $score <= PAPER_MATCH_THRESHOLD ? '相近' : '偏差较大';
            $p['delta_screen_mm'] = round($deltas['screen'], 3);
            $p['delta_thickness_um'] = round($deltas['thickness'], 2);
            $p['delta_color'] = round($deltas['color'], 2);
            $out[] = $p;
        }
        usort($out, static fn(array $a, array $b): int => $a['match_score'] <=> $b['match_score']);
        return $out;
    }

    /**
     * 领用补纸：原子扣减
     * @return array{requisition_id:int,balance:int}
     */
    public function requisition(int $leafId, int $paperId, int $sheets, int $operatorId): array
    {
        if ($sheets <= 0) {
            throw new InvalidArgumentException('领用数量必须大于 0');
        }
        $this->db->beginTransaction();
        try {
            $stmt = $this->db->prepare('SELECT * FROM papers WHERE id = ?');
            $stmt->execute([$paperId]);
            $paper = $stmt->fetch();
            if (!$paper) {
                throw new DomainException('纸张不存在', 404);
            }
            if ((int) $paper['stock_sheets'] < $sheets) {
                throw new DomainException(
                    "库存不足：{$paper['name']} 仅剩 {$paper['stock_sheets']} 张，无法领用 {$sheets} 张",
                    409
                );
            }

            $balance = (int) $paper['stock_sheets'] - $sheets;
            $this->db->prepare('UPDATE papers SET stock_sheets = ? WHERE id = ?')
                ->execute([$balance, $paperId]);

            $this->db->prepare(
                'INSERT INTO requisitions(leaf_id, paper_id, sheets, operator_id) VALUES (?,?,?,?)'
            )->execute([$leafId, $paperId, $sheets, $operatorId]);
            $reqId = (int) $this->db->lastInsertId();

            $this->writeLedger($paperId, -$sheets, $balance, '领用', 'requisition', $reqId, $operatorId);

            // 叶进入修复中
            $this->db->prepare(
                "UPDATE leaves SET status = 'in_repair' WHERE id = ? AND status NOT IN ('completed')"
            )->execute([$leafId]);

            $this->db->commit();
            return ['requisition_id' => $reqId, 'balance' => $balance];
        } catch (Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    /** 退库（领用单作废时把纸还回库存） */
    public function returnRequisition(int $requisitionId, int $operatorId): int
    {
        $this->db->beginTransaction();
        try {
            $stmt = $this->db->prepare('SELECT * FROM requisitions WHERE id = ?');
            $stmt->execute([$requisitionId]);
            $req = $stmt->fetch();
            if (!$req) {
                throw new DomainException('领用单不存在', 404);
            }
            if ($req['status'] === '已退库') {
                throw new DomainException('该领用单已退库', 409);
            }
            $paper = $this->find((int) $req['paper_id']);
            $balance = (int) $paper['stock_sheets'] + (int) $req['sheets'];
            $this->db->prepare('UPDATE papers SET stock_sheets = ? WHERE id = ?')
                ->execute([$balance, (int) $req['paper_id']]);
            $this->db->prepare("UPDATE requisitions SET status = '已退库' WHERE id = ?")
                ->execute([$requisitionId]);
            $this->writeLedger((int) $req['paper_id'], (int) $req['sheets'], $balance, '退库', 'requisition', $requisitionId, $operatorId);
            $this->db->commit();
            return $balance;
        } catch (Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    /** @return array<int,array<string,mixed>> */
    public function ledger(?int $paperId = null, int $limit = 100): array
    {
        $sql = 'SELECT l.*, p.name AS paper_name, p.paper_code, u.display_name AS operator
                  FROM paper_ledger l
                  JOIN papers p ON p.id = l.paper_id
                  LEFT JOIN users u ON u.id = l.operator_id';
        $params = [];
        if ($paperId !== null) {
            $sql .= ' WHERE l.paper_id = ?';
            $params[] = $paperId;
        }
        $sql .= ' ORDER BY l.id DESC LIMIT ' . (int) $limit;
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /* ------------------------------------------------------------------ */

    /**
     * 三维归一化偏差
     * 帘纹：典型区间 0.6~2.2mm，跨度 1.6mm 归一
     * 厚度：典型区间 30~120μm，跨度 90μm 归一
     * 颜色：RGB 欧氏距离 / 441.67（255√3）归一
     */
    private function deltas(array $paper, float $screenMm, float $thicknessUm, int $r, int $g, int $b): array
    {
        $dScreen = abs((float) $paper['screen_spacing_mm'] - $screenMm) / 1.6;
        $dThickness = abs((float) $paper['thickness_um'] - $thicknessUm) / 90.0;
        $colorDist = sqrt(
            ((int) $paper['color_r'] - $r) ** 2 +
            ((int) $paper['color_g'] - $g) ** 2 +
            ((int) $paper['color_b'] - $b) ** 2
        );
        $dColor = $colorDist / sqrt(3 * 255 ** 2);

        $score = PAPER_MATCH_WEIGHTS['color'] * $dColor
            + PAPER_MATCH_WEIGHTS['thickness'] * $dThickness
            + PAPER_MATCH_WEIGHTS['screen'] * $dScreen;

        return ['screen' => $dScreen, 'thickness' => $dThickness, 'color' => $dColor, 'score' => $score];
    }

    private function writeLedger(
        int $paperId, int $change, int $balance, string $reason,
        ?string $refType, ?int $refId, ?int $operatorId
    ): void {
        $this->db->prepare(
            'INSERT INTO paper_ledger(paper_id, change_qty, balance, reason, ref_type, ref_id, operator_id)
             VALUES (?,?,?,?,?,?,?)'
        )->execute([$paperId, $change, $balance, $reason, $refType, $refId, $operatorId]);
    }

    private function validatePaperInput(array $in): void
    {
        foreach (['paper_code', 'name'] as $k) {
            if (trim((string) ($in[$k] ?? '')) === '') {
                throw new InvalidArgumentException("字段 {$k} 不能为空");
            }
        }
        foreach (['screen_spacing_mm', 'thickness_um'] as $k) {
            if (!is_numeric($in[$k] ?? null) || (float) $in[$k] <= 0) {
                throw new InvalidArgumentException("字段 {$k} 必须为正数");
            }
        }
        foreach (['color_r', 'color_g', 'color_b'] as $k) {
            $v = (int) ($in[$k] ?? -1);
            if ($v < 0 || $v > 255) {
                throw new InvalidArgumentException("颜色通道 {$k} 必须在 0~255");
            }
        }
        $exists = $this->db->prepare('SELECT 1 FROM papers WHERE paper_code = ?');
        $exists->execute([trim((string) $in['paper_code'])]);
        if ($exists->fetchColumn()) {
            throw new DomainException('纸张编号已存在', 409);
        }
    }
}
