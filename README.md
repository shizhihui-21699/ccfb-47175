# 古籍修复档案管理系统

面向古籍保护中心的修复档案系统：修复师在网页上打开每一叶扫描图，圈出**虫蛀、霉斑、絮化、粘连**四类破损，
系统解决线装书**筒子叶正反两面破损对应**、按类型与面积**估算工时**、从纸库按**帘纹间距/厚度/颜色**选配补纸、
领用**实时扣减库存**、修复前后图片**逐叶对比留档**等核心业务。

- 后端：PHP 8 + PDO/SQLite（无框架）
- 前端：原生 HTML/CSS/JavaScript（无构建步骤、无第三方依赖）
- 扫描图：确定性种子生成的仿真刻本 SVG（边栏、版心、鱼尾、竖排文字、四类破损形态、修复补缀效果）

## 快速开始

```bash
# 1. 初始化数据库并写入演示数据（用户、3 部古籍、8 种纸、预置破损与一张已完成档案）
php cli/init.php

# 2. 启动服务（PHP 内置服务器即可，生产环境可用 Nginx/Apache + PHP-FPM）
php -S 127.0.0.1:8000 -t public router.php
```

浏览器打开 <http://127.0.0.1:8000> ，演示账号：

| 角色 | 账号 | 密码 | 权限 |
|---|---|---|---|
| 管理员 | `admin` | `admin123` | 全部功能 + 工时系数维护 |
| 修复师 | `xiufu` | `xiufu123` | 标注、选配、领用、留档 |
| 查阅员 | `chayue` | `chayue123` | 仅查看，不能改纸库/系数 |

## 目录结构

```
config.php                 全局配置（路径、匹配权重、物理尺寸、DPI）
router.php                 内置服务器路由（静态资源 + 页面转发）
cli/
  init.php                 建表 + 演示数据
  e2e-test.mjs             无头浏览器端到端测试（需本机 Chrome）
src/
  bootstrap.php            自动加载、PDO、会话、JSON 工具
  Database.php             表结构
  Geometry.php             多边形面积、筒子页镜像 x′=1−x、坐标校验
  ScanGenerator.php        仿真扫描图（修复前/修复后 SVG）
  DamageService.php        破损区域 CRUD + 穿透对镜像联动
  EstimateService.php      工时系数与按类型面积估算
  PaperService.php         纸库、三维匹配打分、事务化领用/退库、台账
  RepairService.php        修复完成留档、修复图生成
  views/                   页面模板
public/
  index.php                单一入口（页面路由 + JSON API + 图片白名单读取）
  assets/css|js            原生前端
data/                      运行时数据（SQLite、scans、uploads，已 gitignore）
```

## 关键设计

### 1. 筒子叶正反两面的对应关系

线装书一叶对折成筒子页，正反两面属于**同一张纸**。数据模型上每叶有 `front/back` 两条 `leaf_images`，
破损区域存**归一化坐标**（0~1，与分辨率无关）。

- 标注时勾选「穿透纸张（正反面成对）」，保存正面区域后，系统自动在反面生成镜像区域，两条记录 `pair_id` 互链。
- 绕折版轴翻面只做横向镜像、纵向不变：**`x′ = 1 − x, y′ = y`**。该式与折边在左还是在右无关。
- 穿透对的编辑（形状/类型/备注）与删除在一个事务内同步到另一面，不会留下孤立项。
- 前端悬停穿透区域时，在当前面以金色虚线画出它翻面后的镜像位置；可一键跳到另一面的配对区域。

### 2. 面积与工时估算

- 归一化多边形用鞋带公式求面积比例，按图像 DPI 与像素尺寸换算实际平方厘米。
- 工时 = Σ（各类型面积 cm² × 该类型系数 分钟/cm²）。系数按虫蛀 2.4、霉斑 1.1、絮化 1.8、粘连 1.5 预置，管理员可在页面维护。
- **穿透破损正反两面是同一个洞，只计一次**（SQL 中 `pair_id IS NULL OR face='front'`），避免重复计时。

### 3. 补纸三维匹配

对纸库每张纸计算与目标纸张的归一化偏差：

- 颜色：RGB 欧氏距离 / (255√3)
- 厚度：厚度差 / 90μm（典型区间跨度）
- 帘纹：帘纹间距差 / 1.6mm（典型区间跨度）

加权总分 = 0.45×颜色 + 0.30×厚度 + 0.25×帘纹，**分数越低越相近**，≤0.35 标记为「相近」。权重在 `config.php` 可调。

### 4. 库存实时扣减

领用在**单个数据库事务**内完成：校验库存 → 扣减 `papers.stock_sheets` → 写 `requisitions` 领用单 → 写 `paper_ledger` 台账 → 叶状态转「修复中」。
库存不足整体回滚并返回 409；领用单可退库，纸张还回库存并留台账。

### 5. 修复前后逐叶对比留档

完成修复时生成正反面「修复后」SVG（破损处渲染为带帘纹的补纸贴片、补缀针脚；粘连渲染为溜口纸条），
写入 `repair_records`（估算/实耗工时、手法、说明、修复师），叶状态置为「已完成」。
工作台与档案页提供**滑杆式前后对比**，可分别切换正面/反面。

### 6. 安全要点

- 密码 `password_hash` 存储；会话 Cookie 带 HttpOnly、SameSite=Lax。
- 基于角色的接口鉴权（查阅员只读、系数仅管理员）。
- 扫描图经白名单端点读取：`realpath` 限定在 `data/` 内防路径穿越，后缀白名单（svg/png/jpg）。
- 所有输出经 `htmlspecialchars` 转义；API 输入集中校验。

## 主要 API

统一 `POST ?action=<name>`，JSON 请求/响应（登录接口免鉴权，其余需会话）：

| action | 说明 |
|---|---|
| `login` / `logout` / `me` | 认证 |
| `leaf_detail` | 叶的图像、区域、估算、领用、档案聚合数据 |
| `region_create` / `region_update` / `region_delete` | 破损区域（穿透对自动镜像/联动） |
| `estimate` / `coefficients_get` / `coefficients_update` | 工时 |
| `papers` / `paper_create` / `paper_suggest` | 纸库与匹配 |
| `requisition_create` / `requisition_return` / `ledger` | 领用、退库、台账 |
| `repair_complete` / `repair_record` / `archive` | 修复留档 |
| `image` | 数据目录图片白名单读取（GET） |

## 端到端测试

```bash
# 启动服务后，另开终端：
"/Applications/Google Chrome.app/Contents/MacOS/Google Chrome" \
  --headless --disable-gpu --remote-debugging-port=9222 \
  --user-data-dir=/tmp/chrome-e2e about:blank &
node cli/e2e-test.mjs
```

覆盖：登录 → 进入空白叶 → 画布多边形圈选穿透虫蛀 → 反面镜像坐标与面积校验 → 工时渲染 →
补纸推荐 → 领用扣减 → 完成留档 → 前后对比图加载 → 控制台无异常。

## 说明与限制

- 扫描图与纸张参数均为**模拟样例**；真实使用时由修复师上传扫描件（`leaf_images.is_generated=0` 的图不会被系统重新生成覆盖）。
- SQLite 适合单机/小规模部署；多修复师并发规模较大时，把 PDO DSN 切到 MySQL/PostgreSQL 即可，SQL 均为通用写法。
