# chencongbao/tianai-captcha-php

Laravel 13 独立扩展，PHP 8.3+ 和 GD。按 [TAC Web 1.5.6](https://github.com/dromara/tianai-captcha/blob/master/readme.md) 的 HTTP 协议实现，不依赖 Java。包含 PHP 后端和独立增强组件，不打包上游 SDK 或图片。默认 GD 绘制抽象背景，文字点选使用英文字母。

## 选择题型和前端

| 接入方式 | 题型标识 | 资源 |
| --- | --- | --- |
| 官方 SDK | 滑块 `SLIDER`、旋转 `ROTATE`、滑动还原 `CONCAT`、文字点选 `WORD_IMAGE_CLICK`、工作量证明 `POW` | TAC Web 1.5.6 原版 JS、CSS、图片 |
| 自研组件 | 上涨曲线 `RISE`、曲线绘制 `DRAW`、滑动曲线 `CURVE`、`CURVE2`、`CURVE3`、二维滑块 `SLIDER_V2`、角度 `ANGLE`、乱序拼图 `PUZZLE` | [enhanced.js](resources/enhanced.js) |
| 自研组件，需字体 | 刮刮乐 `SCRATCH`、图标 `ICON`、语序 `ORDER`、语义 `MEANING` | enhanced.js、服务端 GD FreeType 和字体文件 |

默认只开启第一行。**只接原版滑块**时，完成安装、原版资源和示例 A，再按业务端示例核销。**接自研题型**时，修改允许列表，使用示例 B。两个组件可独立使用。`RANDOM` 是实验室选题按钮，不能作为 API 的 type 传入。

## 安装与配置

从 Laravel 应用根目录执行，假定包位于 `packages/chencongbao/tianai-captcha-php`。当前 luckypay-zh 宿主要求 PHP 8.5，请先确认命令行版本和 Web 进程版本一致。

```sh
php -v
php -r 'var_dump(extension_loaded("gd"), function_exists("imagettftext"));'
composer config repositories.tianai path packages/chencongbao/tianai-captcha-php
composer require 'chencongbao/tianai-captcha-php:*@dev'
php artisan vendor:publish --tag=tianai-config
php artisan route:list --name=tianai
```

以上为本地 path 安装，构建环境也须有该目录。Composer 自动发现 `Chencongbao\Tianai\CaptchaServiceProvider`。若应用关闭包发现，在 `bootstrap/providers.php` 手动注册该类。独立安装默认启用路由。若由宿主管理接口，在 config/tianai.php 设置 `'routes_enabled' => false`，重建配置和路由缓存。关闭后仍可解析 Captcha 服务。多后台包在 register 阶段自动关闭全局路由。独立安装默认应看到 `tianai.gen` 和 `tianai.check` 两条 POST 路由。无需为包新建数据表。发布命令只复制配置，前端资源单独放置。

在应用的 `config/tianai.php` 中按需替换或新增以下键，其余保留。以下示例允许两种题型，分别用于后面的两个示例。

```php
'types' => ['SLIDER', 'CURVE2'],
'scenes' => ['login'],
'prefix' => 'captcha',
'middleware' => ['throttle:30,1'],
'store' => null,
'ttl' => 90,
'proof_ttl' => 120,
```

- `store` 是 Laravel 缓存仓库名。null 沿用默认仓库，需跨请求持久化并支持原子锁。多节点共用同一 Redis 仓库、前缀和时钟，不能使用 array 或 null 缓存驱动。应用之间应隔离缓存。
- 要体验所有题型，可把 `types` 替换成 `array_merge(['SLIDER', 'ROTATE', 'CONCAT', 'WORD_IMAGE_CLICK', 'POW'], \Chencongbao\Tianai\Enhanced::TYPES)`。正式环境只开放业务需要的类型。
- 开启表格第三行时，新增 `'enhanced_font' => resource_path('fonts/captcha.ttf'),`。自行放置有使用权、PHP 可读、覆盖中文及 ★ ● ▲ ◆ ■ ♥ 的字体。原版文字点选单独使用 `font` 和 `alphabet`，切换中文时设置中文字体路径及至少六个不同的汉字。
- `backgrounds` 接受本地可信 JPEG/PNG 绝对路径数组，建议 600 × 360。留空时自动绘图。
- 修改后按宿主流程重建已有的配置和路由缓存，重启常驻进程。已发布的配置升级时请对照[包默认配置](config/tianai.php)合并，保留业务自定义值。

## 前端接入

两个示例均假设页面和 API 同源，使用默认路由前缀。在已有业务表单里放以下公共部分，再选 A 或 B。示例按钮替代该表单的提交按钮；Laravel web 表单仍需保留自己的 `@csrf`。每次提交后若业务失败或请求结果不明，重新取题，不复用凭证。

```html
<div id="captcha-box"></div>
<input id="captcha-proof" type="hidden" name="captcha_token">
<button type="button" id="captcha-retry">换一题</button>
<button type="submit" id="business-submit" disabled>提交</button>
<p id="captcha-status" role="status"></p>
<script>
const box = document.getElementById('captcha-box');
const retry = document.getElementById('captcha-retry');
const proof = document.getElementById('captcha-proof');
const submitButton = document.getElementById('business-submit');
const statusText = document.getElementById('captcha-status');
function resetProof() {
  proof.value = '';
  submitButton.disabled = true;
  statusText.textContent = '请完成验证';
}
function finish(res) {
  resetProof();
  if (res.code === 200 && res.data?.id) {
    proof.value = res.data.id;
    submitButton.disabled = false;
    statusText.textContent = '已通过，请提交';
  } else {
    statusText.textContent = '验证失败，请换一题';
  }
}
</script>
```

### A · 官方滑块

将[官方 tac-web.zip](https://gitee.com/dromara/tianai-captcha/releases/download/tianai-captcha-1.5.6/tac-web.zip) 中的 `tac/` 整目录放到 `public/tac/`，保留 `images/` 和相对路径。沿用默认 300 × 180 布局及 242 px 拖动行程。其他原版题型替换 URL 中的 `SLIDER`，同步调整允许列表和服务端核销类型。

```html
<link rel="stylesheet" href="/tac/css/tac.css">
<script src="/tac/js/tac.min.js"></script>
<script>
const tac = new TAC({
  bindEl: '#captcha-box',
  requestCaptchaDataUrl: '/captcha/gen?type=SLIDER',
  validCaptchaUrl: '/captcha/check',
  validSuccess: finish,
  validFail: finish
});
retry.onclick = () => { resetProof(); tac.init(); };
retry.click();
</script>
```

### B · 自研滑动曲线 2

从应用根目录复制独立脚本。更新包后也要同步该文件。

```sh
mkdir -p public/vendor/tianai
cp packages/chencongbao/tianai-captcha-php/resources/enhanced.js public/vendor/tianai/enhanced.js
```

组件内部默认使用实验室路径。**接 Laravel 必须传入第五个参数**，生成地址可以带 scene 查询参数，组件自动追加 type。第四个参数接收实验室风控等级，正式接口没有此字段，传空函数即可。每次换题使用新节点，忽略旧题的异步回调。

```html
<style>
#captcha-box .enhanced { width: 300px; max-width: 100%; }
#captcha-box canvas { display: block; width: 100%; height: auto; touch-action: none; }
#captcha-box .prompt, #captcha-box .actions { display: flex; align-items: center; gap: 8px; margin: 8px 0; }
</style>
<script src="/vendor/tianai/enhanced.js"></script>
<script>
async function loadChallenge() {
  resetProof();
  const mount = document.createElement('div');
  box.replaceChildren(mount);
  try {
    await window.enhancedCaptcha(mount, 'CURVE2',
      res => { if (mount.isConnected) finish(res); },
      () => {},
      { gen: '/captcha/gen', check: '/captcha/check' }
    );
  } catch {
    if (mount.isConnected) statusText.textContent = '加载失败，请换一题';
  }
}
retry.onclick = loadChallenge;
loadChallenge();
</script>
```

## 接口与业务核销

| 步骤 | 请求 | 成功结果 |
| --- | --- | --- |
| 出题 | `POST /captcha/gen?type=SLIDER`，省略 query 中的 type 时使用 SLIDER | `data.id` 为题目 ID，图片或计算参数交给对应组件 |
| 答题 | `POST /captcha/check`，JSON 包含题目 `id` 和组件生成的 `data` 对象 | `data.id` 为新签发的 48 位一次性凭证 |
| 业务提交 | 原业务接口携带 `captcha_token` | 业务控制器调用 `verify`，返回 true 后继续业务校验 |

两个包接口成功时 HTTP 200、业务码 200。普通失败时 HTTP 200、业务码 4001、data 为 null。后端不会返回答案、评分或诊断数据。请勿把题目 ID 当成凭证，也不要把凭证放入 URL 或日志。

在已有控制器方法注入 `Illuminate\Http\Request $request` 和 `Chencongbao\Tianai\Captcha $captcha`，放在实际业务操作之前。示例 A 使用 SLIDER，示例 B 把固定值换成 CURVE2。

```php
$input = $request->validate(['captcha_token' => ['required', 'string', 'size:48']]);
abort_unless($captcha->verify($input['captcha_token'], $request, 'SLIDER', 'login'), 422, '请重新验证');
// 继续原有身份校验及业务逻辑。
```

- **题型由业务服务端决定。** 不要从客户端读取核销类型。独立包核销必须同时指定第三个参数（题型）和第四个参数（业务场景），缺少任一项将返回 false。一次核销只指定一个类型，不可循环尝试。需要多题型策略时，应在服务端保存本次选定的类型并在核销时取回。
- 题目默认 90 秒，同一来源答错也会消耗。凭证默认 120 秒，核销时即消耗，类型不符也需重做。两阶段都绑定 IP 和 User-Agent，需正确配置可信代理。凭证绑定业务场景，账号和会话约束由宿主业务负责。
- 验证码不能代替身份验证、交易授权或业务限流。回滚时先将业务切回原有验证方式，再移除页面调用、包依赖及相关路由配置，重建应用缓存。

### 从旧版升级

1. 独立包默认场景为 `login`。若启用找回密码等入口，把 `scenes` 改为 `['login', 'reset']`。出题 URL 使用 `/captcha/gen?scene=reset&type=SLIDER`，自研组件的 gen 可填 `/captcha/gen?scene=reset`。默认仍可用原来的登录出题地址。校验沿用题目中保存的场景。业务代码固定传入对应场景，例如 `verify($token, $request, 'SLIDER', 'reset')`，不得照抄客户端参数。
2. 同步升级业务核销代码、PHP 包和自研脚本，旧题及旧凭证需重新验证。多后台已有服务端独立 cache_namespace（含后台、用途和策略版本），保留其三参数核销兼容。缓存或锁异常时本次操作失败，不重发旧答案。回滚时同时恢复旧业务调用和包版本。
3. 出题与校验都使用 JSON。独立路由及实验室限制 256 KiB（413），非 JSON 返回 415。原版 SDK 支持最多 4096 点，自研组件将连续轨迹压到 2048 点内，适配多后台已有的 128 KiB 限制。Web 服务器也应设置相应请求体上限，避免在 Laravel 中间件运行前读取过大请求。
4. 启用独立路由时启动检查资源，错误写入服务日志；出题时再次验证所需资源，无效时拒绝出题。背景限本地 JPEG/PNG，每张最多 8 MiB、800 万像素。字体检查文件可用性，实际字形覆盖仍需目测。
5. 自研组件直连请求超时 15 秒。网络失败时点击重取，不自动提交旧答案。宿主提供 question 和 submit 时可注入 retry 回调，也可用宿主换题按钮。官方 SDK 文件无需替换。

## 联调与排查

1. 检查两条 POST 路由及静态资源，再完成一次验证。在浏览器网络面板确认两次响应的 ID 不同。使用测试业务入口确认有效凭证仅首次核销成功，重复、过期、错题型均被拒绝。
2. 404 或 405 时核对 prefix、请求方法、路由缓存和反向代理。默认路径不含 `/api`。419 时检查自定义 web 中间件和 CSRF 请求头。429 表示触发限流，等待恢复，默认两个接口共用 `throttle:30,1`。
3. 4001 时先换题；持续失败则检查类型大小写、缓存跨请求读写、IP 和 User-Agent 是否稳定、是否进入临时限制。业务端 422 时核对凭证来源、类型和过期时间。
4. 自研组件空白时先查 JS 路径、第五参数和允许列表。中文或图标缺字时检查 Web 进程的 FreeType、字体权限及字形覆盖。使用内容安全策略时需允许图片 data URL，POW 还应检查 Worker 和 WebAssembly 的浏览器报错。

## 增强风控

配置项见 config/tianai.php 的 risk。上游 SDK 无须修改。规则由本包独立实现，评分为启发式信号，不代表作弊概率。

- 默认 enforce。observe 记录评分与重复指纹，不按评分拦截或累计失败。off 停用增强逻辑。两种模式均保留基础答案、事件、一次性核销和路由限流。改配置后重建配置缓存并重启常驻进程。升级前签发的旧题需刷新。
- 拖动题检查时间一致性、采样、路径长度、速度和加速度变化。绘制和刮刮乐不按直线拖动的绕行和匀速规则评分。点选题只用相对图片的点击坐标和时间间隔，不混用页面移动坐标。POW 单独校验计算结果，不做人机轨迹评分。
- 同 IP、同题型的相对位移和时间间隔生成摘要，默认保留 300 秒。重复轨迹或评分达到 70 时拒绝。客户端只收到通用失败信息。两次操作相似但不完全相同时可能无法识别。
- 消耗有效题目后，答错或风控拒绝记 1 分，重复轨迹记 2 分。每次失败重新计时，连续 120 秒无失败清零。累计 4 分后需重新取题，拖动及点选收紧位置容差，拒绝阈值降为 55，POW 任务数翻倍。累计 10 分暂停该 IP 出题和答题 90 秒。已经签发的凭证仍按原有效期核销。
- 共享出口的用户可能互相影响。建议首次上线先用 observe 并开启 risk.log，结合真实触屏和鼠标样本评估误拒后再启用 enforce。日志只记录题型、模式、严格状态、分数、信号和拒绝判断。出现误拒切回 observe，旧计数和指纹按 TTL 过期。多节点需共享缓存并同步时间。

## 测试

包目录安装依赖后执行 php tests/run.php，或在当前目录执行 php tests/run.php ../../../vendor/autoload.php 复用应用依赖。只用内存缓存，不读取应用业务数据。

## 本机验证码实验室

在本仓库的包目录执行 `sh tests/lab/start.sh /绝对路径/tac-web.zip`，访问 http://127.0.0.1:18462/ 。省略参数使用 /tmp/taczh.zip。脚本使用 Mac 的 Homebrew PHP 8.5、宿主 vendor 和官方 TAC Web 1.5.6 压缩包，校验文件摘要后解压到独立临时目录。Ctrl+C 停止，重启后使用新的文件缓存。

实验室提供 17 种题型和一个随机入口。测试页直接调用包服务，跳过宿主路由限流，每次成功立即核销测试凭证。正式接口不返回诊断信息。答错时单独估算轨迹参考分，POW 无轨迹分。刷新清空界面记录，不重置风控计数。禁止部署测试路由至公网。

### 自研题型

官方 TAC 1.5.6 负责原有五种，resources/enhanced.js 用 Canvas 和 Pointer Events 实现另外十二种。新增题型是根据名称设计的交互，不依赖商业版 SDK。随机入口从全部 17 种中抽取，点「换一题」重新抽取。随机仅用于体验，不作为服务端风控决策。

| 题型 | 操作 |
| --- | --- |
| RISE / DRAW | 从白点沿上涨曲线或波形连续描到金点 |
| CURVE / CURVE2 / CURVE3 | 拖动滑杆，沿拱线、波浪线或复合曲线将球移入金环 |
| SLIDER_V2 | 直接拖动拼块，对准二维缺口 |
| ANGLE | 用滑杆转动白针，对齐金色指针 |
| SCRATCH | 来回刮开中央区域，输入四位数字后确认 |
| ICON / ORDER / MEANING | 按图标顺序、四字成语语序或文字描述点选后确认 |
| PUZZLE | 按小图还原六块拼图，每点两块交换一次，完成后确认 |

实验室路由局部启用 Enhanced::TYPES，并使用本机 Arial Unicode 字体。Laravel 默认允许列表保持原五项。移植时需提供 GD FreeType 及覆盖字形的 enhanced_font 路径。新增题型回归测试使用 `php tests/enhanced.php ../../../vendor/autoload.php`，第二个参数可传字体绝对路径。中文题库为体验样本，未做生产防护有效性评估。
