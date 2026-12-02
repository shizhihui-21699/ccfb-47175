<?php
/**
 * 单一入口
 * 页面：?r=books|book|leaf|papers|archive|login
 * API ：?action=xxx（JSON in / JSON out）
 * 图片：?action=image&path=scans/xxx.svg（仅允许数据目录内白名单后缀）
 */
declare(strict_types=1);

require_once __DIR__ . '/../src/bootstrap.php';

$pdo = db();
$route = $_GET['r'] ?? 'home';
$action = $_GET['action'] ?? null;

/* ---------------- API 路由 ---------------- */
if ($action !== null) {
    header('Content-Type: application/json; charset=utf-8');
    try {
        dispatchApi($pdo, $action);
    } catch (DomainException $e) {
        json_out(['error' => $e->getMessage()], $e->getCode() >= 400 ? (int) $e->getCode() : 400);
    } catch (InvalidArgumentException $e) {
        json_out(['error' => $e->getMessage()], 422);
    } catch (Throwable $e) {
        error_log($e->getMessage());
        json_out(['error' => '服务器内部错误：' . $e->getMessage()], 500);
    }
    exit;
}

/* ---------------- 页面路由 ---------------- */
$publicPages = ['login'];
if (!in_array($route, $publicPages, true)) {
    require_login();
}

switch ($route) {
    case 'login':
        if (current_user()) {
            header('Location: ?r=books');
            exit;
        }
        view('login');
        break;

    case 'home':
    case 'books':
        $books = $pdo->query(
            "SELECT b.*,
                    (SELECT COUNT(*) FROM leaves l WHERE l.book_id = b.id) AS leaf_count,
                    (SELECT COUNT(*) FROM leaves l WHERE l.book_id = b.id AND l.status = 'completed') AS done_count
               FROM books b ORDER BY b.id"
        )->fetchAll();
        view('books', ['books' => $books]);
        break;

    case 'book':
        $bookId = (int) ($_GET['id'] ?? 0);
        $book = fetchBook($pdo, $bookId);
        $leaves = $pdo->prepare(
            "SELECT l.*,
                    (SELECT COUNT(*) FROM damage_regions r WHERE r.leaf_id = l.id) AS region_count,
                    (SELECT ROUND(SUM(CASE WHEN pair_id IS NULL OR face='front' THEN area_cm2 ELSE 0 END),2)
                       FROM damage_regions r WHERE r.leaf_id = l.id) AS area_cm2,
                    rr.id AS record_id
               FROM leaves l
               LEFT JOIN repair_records rr ON rr.leaf_id = l.id
              WHERE l.book_id = ? ORDER BY l.leaf_no"
        );
        $leaves->execute([$bookId]);
        view('book', ['book' => $book, 'leaves' => $leaves->fetchAll()]);
        break;

    case 'leaf':
        $leafId = (int) ($_GET['id'] ?? 0);
        $leaf = fetchLeaf($pdo, $leafId);
        $book = fetchBook($pdo, (int) $leaf['book_id']);
        $coef = (new EstimateService($pdo))->coefficients();
        view('leaf', ['leaf' => $leaf, 'book' => $book, 'coefficients' => $coef]);
        break;

    case 'papers':
        view('papers');
        break;

    case 'archive':
        $rows = $pdo->query(
            "SELECT rr.*, l.leaf_no, b.id AS book_id, b.title, b.accession_no,
                    u.display_name AS restorer_name
               FROM repair_records rr
               JOIN leaves l ON l.id = rr.leaf_id
               JOIN books b ON b.id = l.book_id
               LEFT JOIN users u ON u.id = rr.restorer_id
              ORDER BY rr.completed_at DESC"
        )->fetchAll();
        view('archive', ['records' => $rows]);
        break;

    default:
        http_response_code(404);
        echo '页面不存在';
}

/* ================================================================== */

function fetchBook(PDO $pdo, int $id): array
{
    $stmt = $pdo->prepare('SELECT * FROM books WHERE id = ?');
    $stmt->execute([$id]);
    $book = $stmt->fetch();
    if (!$book) {
        http_response_code(404);
        exit('古籍不存在');
    }
    return $book;
}

function fetchLeaf(PDO $pdo, int $id): array
{
    $stmt = $pdo->prepare('SELECT * FROM leaves WHERE id = ?');
    $stmt->execute([$id]);
    $leaf = $stmt->fetch();
    if (!$leaf) {
        http_response_code(404);
        exit('书叶不存在');
    }
    return $leaf;
}

function dispatchApi(PDO $pdo, string $action): void
{
    /* 图片读取不走 JSON */
    if ($action === 'image') {
        serveDataFile();
        return;
    }

    /* 登录接口免鉴权 */
    if ($action === 'login') {
        $in = json_input();
        $stmt = $pdo->prepare('SELECT * FROM users WHERE username = ?');
        $stmt->execute([trim((string) ($in['username'] ?? ''))]);
        $user = $stmt->fetch();
        if (!$user || !password_verify((string) ($in['password'] ?? ''), $user['password_hash'])) {
            throw new DomainException('用户名或密码错误', 401);
        }
        session_start_once();
        session_regenerate_id(true);
        $_SESSION['uid'] = (int) $user['id'];
        json_out(['ok' => true, 'user' => [
            'id' => (int) $user['id'],
            'username' => $user['username'],
            'display_name' => $user['display_name'],
            'role' => $user['role'],
        ]]);
    }

    if ($action === 'logout') {
        session_start_once();
        $_SESSION = [];
        session_destroy();
        json_out(['ok' => true]);
    }

    if ($action === 'me') {
        json_out(['user' => current_user()]);
    }

    $user = require_login();
    $uid = (int) $user['id'];
    $in = json_input();
    $damage = new DamageService($pdo);
    $papers = new PaperService($pdo);
    $estimate = new EstimateService($pdo);
    $repair = new RepairService($pdo);

    switch ($action) {
        /* ---------- 古籍 / 书叶 ---------- */
        case 'books':
            json_out($pdo->query(
                "SELECT b.*,
                        (SELECT COUNT(*) FROM leaves l WHERE l.book_id=b.id) AS leaf_count,
                        (SELECT COUNT(*) FROM leaves l WHERE l.book_id=b.id AND l.status='completed') AS done_count
                   FROM books b ORDER BY b.id"
            )->fetchAll());

        case 'book_detail':
            $bookId = (int) ($in['book_id'] ?? 0);
            $stmt = $pdo->prepare('SELECT * FROM books WHERE id = ?');
            $stmt->execute([$bookId]);
            $book = $stmt->fetch();
            if (!$book) {
                throw new DomainException('古籍不存在', 404);
            }
            $ls = $pdo->prepare('SELECT * FROM leaves WHERE book_id = ? ORDER BY leaf_no');
            $ls->execute([$bookId]);
            json_out(['book' => $book, 'leaves' => $ls->fetchAll()]);

        case 'leaf_detail':
            $leafId = (int) ($in['leaf_id'] ?? 0);
            $stmt = $pdo->prepare(
                'SELECT l.*, b.id AS book_id, b.title, b.accession_no
                   FROM leaves l JOIN books b ON b.id = l.book_id WHERE l.id = ?'
            );
            $stmt->execute([$leafId]);
            $leaf = $stmt->fetch();
            if (!$leaf) {
                throw new DomainException('书叶不存在', 404);
            }
            $imgs = $pdo->prepare('SELECT * FROM leaf_images WHERE leaf_id = ? ORDER BY face');
            $imgs->execute([$leafId]);
            $reqs = $pdo->prepare(
                'SELECT q.*, p.name AS paper_name, p.paper_code
                   FROM requisitions q JOIN papers p ON p.id = q.paper_id
                  WHERE q.leaf_id = ? ORDER BY q.id DESC'
            );
            $reqs->execute([$leafId]);
            json_out([
                'leaf' => $leaf,
                'images' => $imgs->fetchAll(),
                'regions' => $damage->listForLeaf($leafId),
                'estimate' => $estimate->estimate($leafId),
                'coefficients' => $estimate->coefficients(),
                'requisitions' => $reqs->fetchAll(),
                'record' => $repair->getRecord($leafId),
            ]);

        /* ---------- 破损区域（筒子页镜像成对） ---------- */
        case 'region_create':
            $leafId = (int) ($in['leaf_id'] ?? 0);
            $res = $damage->create($leafId, $in, $uid);
            $repair->regenerateBeforeImages($leafId);
            json_out($res + ['ok' => true], 201);

        case 'region_update':
            $damage->update((int) ($in['region_id'] ?? 0), $in, $uid);
            $row = $pdo->prepare('SELECT leaf_id FROM damage_regions WHERE id = ?');
            $row->execute([(int) $in['region_id']]);
            $repair->regenerateBeforeImages((int) $row->fetchColumn());
            json_out(['ok' => true]);

        case 'region_delete':
            $row = $pdo->prepare('SELECT leaf_id FROM damage_regions WHERE id = ?');
            $row->execute([(int) ($in['region_id'] ?? 0)]);
            $leafId = (int) $row->fetchColumn();
            $damage->delete((int) $in['region_id']);
            if ($leafId) {
                $repair->regenerateBeforeImages($leafId);
            }
            json_out(['ok' => true]);

        case 'estimate':
            json_out($estimate->estimate((int) ($in['leaf_id'] ?? 0)));

        case 'coefficients_get':
            json_out($estimate->coefficients());

        case 'coefficients_update':
            if ($user['role'] !== '管理员') {
                throw new DomainException('仅管理员可维护工时系数', 403);
            }
            $estimate->updateCoefficients($in['coefficients'] ?? []);
            json_out(['ok' => true, 'coefficients' => $estimate->coefficients()]);

        /* ---------- 纸库 ---------- */
        case 'papers':
            json_out($papers->all());

        case 'paper_create':
            if ($user['role'] === '查阅员') {
                throw new DomainException('无权新建纸张', 403);
            }
            $id = $papers->create($in);
            json_out(['ok' => true, 'id' => $id], 201);

        case 'paper_suggest':
            // 目标参数可直接传入，或指定一张纸作为比对基准
            if (!empty($in['paper_id'])) {
                $base = $papers->find((int) $in['paper_id']);
                $list = $papers->suggest(
                    (float) $base['screen_spacing_mm'], (float) $base['thickness_um'],
                    (int) $base['color_r'], (int) $base['color_g'], (int) $base['color_b'],
                    (int) $base['id']
                );
            } else {
                $list = $papers->suggest(
                    (float) ($in['screen_spacing_mm'] ?? 0),
                    (float) ($in['thickness_um'] ?? 0),
                    (int) ($in['color_r'] ?? 0), (int) ($in['color_g'] ?? 0), (int) ($in['color_b'] ?? 0)
                );
            }
            json_out($list);

        case 'requisition_create':
            $res = $papers->requisition(
                (int) ($in['leaf_id'] ?? 0),
                (int) ($in['paper_id'] ?? 0),
                (int) ($in['sheets'] ?? 0),
                $uid
            );
            json_out($res + ['ok' => true], 201);

        case 'requisition_return':
            $balance = $papers->returnRequisition((int) ($in['requisition_id'] ?? 0), $uid);
            json_out(['ok' => true, 'balance' => $balance]);

        case 'ledger':
            json_out($papers->ledger(isset($in['paper_id']) ? (int) $in['paper_id'] : null));

        /* ---------- 修复留档 ---------- */
        case 'repair_complete':
            $res = $repair->complete((int) ($in['leaf_id'] ?? 0), $in, $uid);
            json_out($res + ['ok' => true]);

        case 'repair_record':
            json_out(['record' => $repair->getRecord((int) ($in['leaf_id'] ?? 0))]);

        case 'archive':
            json_out($pdo->query(
                "SELECT rr.*, l.leaf_no, b.id AS book_id, b.title, b.accession_no,
                        u.display_name AS restorer_name
                   FROM repair_records rr
                   JOIN leaves l ON l.id = rr.leaf_id
                   JOIN books b ON b.id = l.book_id
                   LEFT JOIN users u ON u.id = rr.restorer_id
                  ORDER BY rr.completed_at DESC"
            )->fetchAll());

        default:
            throw new DomainException("未知接口：{$action}", 404);
    }
}

/** 数据目录文件白名单读取，防止路径穿越 */
function serveDataFile(): void
{
    $rel = (string) ($_GET['path'] ?? '');
    if ($rel === '' || str_contains($rel, "\0")) {
        http_response_code(400);
        exit;
    }
    $real = realpath(DATA_DIR . '/' . ltrim($rel, '/'));
    $base = realpath(DATA_DIR);
    if ($real === false || $base === false || !str_starts_with($real, $base . DIRECTORY_SEPARATOR)) {
        http_response_code(403);
        exit;
    }
    $ext = strtolower(pathinfo($real, PATHINFO_EXTENSION));
    $allowed = ['svg' => 'image/svg+xml', 'png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg'];
    if (!isset($allowed[$ext]) || !is_file($real)) {
        http_response_code(404);
        exit;
    }
    header('Content-Type: ' . $allowed[$ext] . '; charset=utf-8');
    header('Cache-Control: no-cache');
    readfile($real);
}
