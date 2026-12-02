<?php
/**
 * 全局配置
 */
declare(strict_types=1);

define('APP_NAME', '古籍修复档案管理系统');
define('APP_ROOT', __DIR__);
define('DATA_DIR', APP_ROOT . '/data');
define('DB_PATH',  DATA_DIR . '/app.sqlite');
define('SCAN_DIR', DATA_DIR . '/scans');
define('UPLOAD_DIR', DATA_DIR . '/uploads');

// 图像物理参数：演示用扫描图按 300dpi 换算实际面积
// 缺省页面物理尺寸（厘米）：筒子叶半页约 20cm × 28cm
define('DEFAULT_PAGE_WIDTH_CM', 20.0);
define('DEFAULT_PAGE_HEIGHT_CM', 28.0);
define('DEFAULT_DPI', 300);

// 纸库匹配权重（颜色 / 厚度 / 帘纹），合计 1.0
const PAPER_MATCH_WEIGHTS = [
    'color'     => 0.45,
    'thickness' => 0.30,
    'screen'    => 0.25,
];

// 匹配分低于该值视为“相近可用”
const PAPER_MATCH_THRESHOLD = 0.35;

date_default_timezone_set('Asia/Shanghai');

if (!is_dir(DATA_DIR)) {
    mkdir(DATA_DIR, 0775, true);
}
