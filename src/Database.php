<?php
/**
 * 数据库结构与迁移
 */
declare(strict_types=1);

final class Database
{
    public static function migrate(PDO $pdo): void
    {
        $pdo->exec(<<<SQL
CREATE TABLE IF NOT EXISTS users (
    id           INTEGER PRIMARY KEY AUTOINCREMENT,
    username     TEXT NOT NULL UNIQUE,
    password_hash TEXT NOT NULL,
    display_name TEXT NOT NULL,
    role         TEXT NOT NULL CHECK(role IN ('管理员','修复师','查阅员')),
    created_at   TEXT NOT NULL DEFAULT (datetime('now','localtime'))
);

CREATE TABLE IF NOT EXISTS books (
    id           INTEGER PRIMARY KEY AUTOINCREMENT,
    accession_no TEXT NOT NULL UNIQUE,          -- 馆藏号
    title        TEXT NOT NULL,                 -- 书名
    dynasty      TEXT,                          -- 朝代
    edition      TEXT,                          -- 版本
    binding      TEXT NOT NULL DEFAULT '线装',
    total_leaves INTEGER NOT NULL DEFAULT 0,    -- 叶数
    paper_kind   TEXT,                          -- 纸张类型
    description  TEXT,
    created_at   TEXT NOT NULL DEFAULT (datetime('now','localtime'))
);

CREATE TABLE IF NOT EXISTS leaves (
    id           INTEGER PRIMARY KEY AUTOINCREMENT,
    book_id      INTEGER NOT NULL REFERENCES books(id) ON DELETE CASCADE,
    leaf_no      INTEGER NOT NULL,              -- 第几叶
    fold_edge    TEXT NOT NULL DEFAULT 'left' CHECK(fold_edge IN ('left','right')),
    status       TEXT NOT NULL DEFAULT 'pending'
                 CHECK(status IN ('pending','annotated','in_repair','completed')),
    UNIQUE(book_id, leaf_no)
);

CREATE TABLE IF NOT EXISTS leaf_images (
    id         INTEGER PRIMARY KEY AUTOINCREMENT,
    leaf_id    INTEGER NOT NULL REFERENCES leaves(id) ON DELETE CASCADE,
    face       TEXT NOT NULL CHECK(face IN ('front','back')),
    file_path  TEXT NOT NULL,                   -- 数据目录内相对路径
    width_px   INTEGER NOT NULL,
    height_px  INTEGER NOT NULL,
    dpi        INTEGER NOT NULL,
    is_generated INTEGER NOT NULL DEFAULT 1,    -- 1 系统仿真图 0 人工上传
    UNIQUE(leaf_id, face)
);

-- 工时系数（每平方厘米所需分钟），可在页面维护
CREATE TABLE IF NOT EXISTS work_coefficients (
    damage_type TEXT PRIMARY KEY,
    minutes_per_cm2 REAL NOT NULL,
    updated_at TEXT NOT NULL DEFAULT (datetime('now','localtime'))
);

CREATE TABLE IF NOT EXISTS damage_regions (
    id          INTEGER PRIMARY KEY AUTOINCREMENT,
    leaf_id     INTEGER NOT NULL REFERENCES leaves(id) ON DELETE CASCADE,
    face        TEXT NOT NULL CHECK(face IN ('front','back')),
    damage_type TEXT NOT NULL CHECK(damage_type IN ('虫蛀','霉斑','絮化','粘连')),
    shape_kind  TEXT NOT NULL CHECK(shape_kind IN ('polygon','rect','ellipse')),
    -- 归一化多边形顶点 [[x,y],...]，坐标 0~1，以图像左上角为原点
    points_json TEXT NOT NULL,
    area_cm2    REAL NOT NULL DEFAULT 0,
    is_through  INTEGER NOT NULL DEFAULT 0,     -- 是否穿透纸张（正反面成对）
    pair_id     INTEGER REFERENCES damage_regions(id) ON DELETE SET NULL,
    note        TEXT,
    created_by  INTEGER REFERENCES users(id),
    created_at  TEXT NOT NULL DEFAULT (datetime('now','localtime'))
);

-- 纸库
CREATE TABLE IF NOT EXISTS papers (
    id            INTEGER PRIMARY KEY AUTOINCREMENT,
    paper_code    TEXT NOT NULL UNIQUE,         -- 编号
    name          TEXT NOT NULL,                -- 纸名
    origin        TEXT,                          -- 产地
    screen_spacing_mm REAL NOT NULL,            -- 帘纹间距 mm
    thickness_um  REAL NOT NULL,                 -- 厚度 μm
    color_r       INTEGER NOT NULL CHECK(color_r BETWEEN 0 AND 255),
    color_g       INTEGER NOT NULL CHECK(color_g BETWEEN 0 AND 255),
    color_b       INTEGER NOT NULL CHECK(color_b BETWEEN 0 AND 255),
    stock_sheets  INTEGER NOT NULL DEFAULT 0,    -- 库存（张）
    sheet_size_cm TEXT,                          -- 规格
    remark        TEXT,
    created_at    TEXT NOT NULL DEFAULT (datetime('now','localtime'))
);

-- 纸张出入库台账
CREATE TABLE IF NOT EXISTS paper_ledger (
    id          INTEGER PRIMARY KEY AUTOINCREMENT,
    paper_id    INTEGER NOT NULL REFERENCES papers(id),
    change_qty  INTEGER NOT NULL,                -- 正入负出
    balance     INTEGER NOT NULL,                -- 变动后结余
    reason      TEXT NOT NULL,                   -- 领用 / 入库 / 退库
    ref_type    TEXT,                            -- 关联对象类型
    ref_id      INTEGER,
    operator_id INTEGER REFERENCES users(id),
    created_at  TEXT NOT NULL DEFAULT (datetime('now','localtime'))
);

-- 补纸领用单
CREATE TABLE IF NOT EXISTS requisitions (
    id          INTEGER PRIMARY KEY AUTOINCREMENT,
    leaf_id     INTEGER NOT NULL REFERENCES leaves(id) ON DELETE CASCADE,
    paper_id    INTEGER NOT NULL REFERENCES papers(id),
    sheets      INTEGER NOT NULL CHECK(sheets > 0),
    status      TEXT NOT NULL DEFAULT '已领用' CHECK(status IN ('已领用','已退库')),
    operator_id INTEGER REFERENCES users(id),
    created_at  TEXT NOT NULL DEFAULT (datetime('now','localtime'))
);

-- 修复档案（每叶完成后留档）
CREATE TABLE IF NOT EXISTS repair_records (
    id            INTEGER PRIMARY KEY AUTOINCREMENT,
    leaf_id       INTEGER NOT NULL UNIQUE REFERENCES leaves(id) ON DELETE CASCADE,
    estimated_min REAL NOT NULL,                 -- 估算工时（分钟）
    actual_min    REAL,                          -- 实耗工时（分钟）
    method        TEXT,                          -- 修复手法
    summary       TEXT,                          -- 修复说明
    restorer_id   INTEGER REFERENCES users(id),
    completed_at  TEXT NOT NULL DEFAULT (datetime('now','localtime'))
);

CREATE INDEX IF NOT EXISTS idx_regions_leaf ON damage_regions(leaf_id);
CREATE INDEX IF NOT EXISTS idx_leaves_book  ON leaves(book_id);
CREATE INDEX IF NOT EXISTS idx_ledger_paper ON paper_ledger(paper_id);
SQL);
    }
}
