<?php
/**
 * 初始化数据库并写入演示数据
 * 用法：php cli/init.php            全新初始化（删除旧库）
 *       php cli/init.php --keep     仅补建表结构，不重置数据
 */
declare(strict_types=1);

require_once __DIR__ . '/../src/bootstrap.php';

$keep = in_array('--keep', $argv, true);

if (!$keep && is_file(DB_PATH)) {
    unlink(DB_PATH);
    echo "已删除旧数据库\n";
}

$pdo = db();
Database::migrate($pdo);
echo "表结构已就绪\n";

if ($keep) {
    exit(0);
}

/* ---------------- 用户 ---------------- */
$users = [
    ['admin',   '管理员·周司理', '管理员', 'admin123'],
    ['xiufu',   '修复师·沈砚秋', '修复师', 'xiufu123'],
    ['chayue',  '查阅员·林书令', '查阅员', 'chayue123'],
];
$userStmt = $pdo->prepare(
    'INSERT INTO users(username, password_hash, display_name, role) VALUES (?,?,?,?)'
);
$uidMap = [];
foreach ($users as [$un, $name, $role, $pwd]) {
    $userStmt->execute([$un, password_hash($pwd, PASSWORD_DEFAULT), $name, $role]);
    $uidMap[$un] = (int) $pdo->lastInsertId();
}
$restorerId = $uidMap['xiufu'];

/* ---------------- 工时系数 ---------------- */
$coefStmt = $pdo->prepare(
    'INSERT INTO work_coefficients(damage_type, minutes_per_cm2) VALUES (?,?)'
);
foreach (EstimateService::DEFAULT_COEFFICIENTS as $type => $minutes) {
    $coefStmt->execute([$type, $minutes]);
}

/* ---------------- 纸库（参数为模拟样例） ---------------- */
$papers = [
    // 编号, 纸名, 产地, 帘纹mm, 厚度μm, R, G, B, 库存, 规格, 备注
    ['Z-001', '乾隆罗纹纸',   '安徽泾县', 1.20, 58,  236, 219, 180, 42, '60×120cm', '帘纹细密，色近米黄，适合清中期刻本补缀'],
    ['Z-002', '棉料绵连纸',   '安徽宣城', 1.80, 45,  242, 232, 205, 68, '66×132cm', '薄而柔韧，宜托裱絮化叶'],
    ['Z-003', '净皮宣纸',     '安徽泾县', 1.50, 72,  238, 226, 196, 35, '70×138cm', '青檀皮料，韧性佳'],
    ['Z-004', '仿古毛边纸',   '福建连城', 2.10, 82,  225, 201, 158, 120,'78×108cm', '帘纹偏宽，色稍深，配晚清民间刻本'],
    ['Z-005', '云母熟宣',     '苏州',     0.90, 64,  245, 236, 216, 26, '60×120cm', '砑光加工纸，配殿本套印书'],
    ['Z-006', '开化纸（仿）', '浙江开化', 1.05, 52,  248, 240, 224, 18, '64×128cm', '洁白细腻，配清初内府本，库存紧张'],
    ['Z-007', '元书纸',       '浙江富阳', 2.30, 95,  216, 190, 142, 90, '75×105cm', '竹纸本色，纤维粗，配普通竹纸印本'],
    ['Z-008', '夹江竹纸',     '四川夹江', 1.95, 68,  232, 214, 174, 54, '70×120cm', '竹浆柔和，西南地区刻本常用'],
];
$paperStmt = $pdo->prepare(
    'INSERT INTO papers
        (paper_code, name, origin, screen_spacing_mm, thickness_um, color_r, color_g, color_b,
         stock_sheets, sheet_size_cm, remark)
     VALUES (?,?,?,?,?,?,?,?,?,?,?)'
);
$ledgerStmt = $pdo->prepare(
    'INSERT INTO paper_ledger(paper_id, change_qty, balance, reason, operator_id) VALUES (?,?,?,?,?)'
);
foreach ($papers as $p) {
    $paperStmt->execute($p);
    $pid = (int) $pdo->lastInsertId();
    $ledgerStmt->execute([$pid, $p[8], $p[8], '入库', $uidMap['admin']]);
}

/* ---------------- 古籍样例 ---------------- */
$books = [
    [
        'accession_no' => '善-0231',
        'title' => '王臨川先生文集',
        'dynasty' => '明',
        'edition' => '嘉靖三十九年撫州刻本',
        'total_leaves' => 6,
        'paper_kind' => '竹纸',
        'description' => '半葉九行十八字，白口，四周單邊。書口下方有刻工名。書衣爲藍絹，舊裝線裝六冊。',
    ],
    [
        'accession_no' => '善-0487',
        'title' => '本草綱目',
        'dynasty' => '清',
        'edition' => '光緒十一年合肥張氏味古齋刻本',
        'total_leaves' => 6,
        'paper_kind' => '毛边纸',
        'description' => '半葉十行二十字，黑口，單魚尾。部分書葉受潮霉結，卷三有蟲蛀串葉。',
    ],
    [
        'accession_no' => '普-1120',
        'title' => '論語集註',
        'dynasty' => '民國',
        'edition' => '民國十二年上海掃葉山房石印本',
        'total_leaves' => 5,
        'paper_kind' => '机制连史纸',
        'description' => '袖珍本，紙質偏脆，書口處多絮化、折痕斷裂，書脊粘連。',
    ],
];
$bookStmt = $pdo->prepare(
    'INSERT INTO books(accession_no, title, dynasty, edition, total_leaves, paper_kind, description)
     VALUES (:accession_no, :title, :dynasty, :edition, :total_leaves, :paper_kind, :description)'
);
$leafStmt = $pdo->prepare(
    'INSERT INTO leaves(book_id, leaf_no, fold_edge, status) VALUES (?,?,?,?)'
);

$damageSvc = new DamageService($pdo);
$repairSvc = new RepairService($pdo);

// 预置破损模板：[面, 类型, 形状, 顶点参数, 是否穿透, 备注]
$seedDamage = [
    [
        ['front', '虫蛀', 'polygon', [[0.62, 0.30], [0.72, 0.28], [0.78, 0.36], [0.74, 0.45], [0.63, 0.43]], true, '蛀洞贯穿筒子页，反面同位置可见'],
        ['front', '霉斑', 'ellipse', ellipsePts(0.28, 0.68, 0.12, 0.09), false, '受潮霉斑，未透背'],
        ['back',  '絮化', 'polygon', [[0.18, 0.12], [0.34, 0.10], [0.38, 0.20], [0.22, 0.24]], false, '書口絮化起毛'],
    ],
    [
        ['front', '粘连', 'rect', Geometry::rectToPoints(0.46, 0.05, 0.56, 0.30), false, '折口處紙頁粘結成塊'],
        ['front', '虫蛀', 'polygon', [[0.70, 0.55], [0.80, 0.52], [0.85, 0.62], [0.76, 0.70]], true, ''],
        ['back',  '霉斑', 'ellipse', ellipsePts(0.35, 0.45, 0.10, 0.14), false, '暗绿色霉斑群'],
    ],
    [
        ['front', '絮化', 'polygon', [[0.30, 0.78], [0.52, 0.74], [0.58, 0.86], [0.36, 0.92]], false, '下半葉纖維蓬鬆'],
        ['back',  '虫蛀', 'ellipse', ellipsePts(0.72, 0.25, 0.07, 0.07), true, '圓蛀洞，透背'],
    ],
];

$bookIndex = 0;
foreach ($books as $b) {
    $bookStmt->execute($b);
    $bookId = (int) $pdo->lastInsertId();

    for ($n = 1; $n <= $b['total_leaves']; $n++) {
        $foldEdge = ($n % 2 === 1) ? 'left' : 'right';
        $leafStmt->execute([$bookId, $n, $foldEdge, 'pending']);
        $leafId = (int) $pdo->lastInsertId();

        // 前 3 叶预置破损，其余保持空白待标注
        if ($n <= 3 && isset($seedDamage[$bookIndex])) {
            foreach ($seedDamage[$bookIndex] as [$face, $type, $shape, $pts, $through, $note]) {
                $damageSvc->create($leafId, [
                    'face' => $face,
                    'damage_type' => $type,
                    'shape_kind' => $shape,
                    'points' => $pts,
                    'is_through' => $through,
                    'note' => $note,
                ], $restorerId);
            }
        }
        $repairSvc->regenerateBeforeImages($leafId);
    }
    $bookIndex++;
}

/* ---------------- 演示一次领用并完成第一叶，留档 ---------------- */
$firstLeaf = (int) $pdo->query('SELECT id FROM leaves ORDER BY id LIMIT 1')->fetchColumn();
$paperSvc = new PaperService($pdo);
$paperSvc->requisition($firstLeaf, 1, 2, $restorerId);
$repairSvc->complete($firstLeaf, [
    'actual_min' => 95.0,
    'method' => '乾揭黴結，選 Z-001 乾隆羅紋紙補綴蟲蛀，漿糊稀釋比例 1:8，書口溜口加固。',
    'summary' => '補紙簾紋、厚度與原紙接近，色澤勻淨；托補後壓板四十八小時，書葉平整。',
], $restorerId);

echo "演示数据写入完成\n";
echo "登录账号：admin / admin123（管理员）、xiufu / xiufu123（修复师）、chayue / chayue123（查阅员）\n";

/**
 * @return array<int,array{0:float,1:float}>
 */
function ellipsePts(float $cx, float $cy, float $rx, float $ry): array
{
    return Geometry::ellipseToPoints($cx, $cy, $rx, $ry);
}
