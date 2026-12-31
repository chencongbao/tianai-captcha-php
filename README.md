# chencongbao/tianai-captcha-php

Laravel 13 独立扩展，PHP 8.3+ 和 GD。按 [TAC Web 1.5.6](https://github.com/dromara/tianai-captcha/blob/master/readme.md) 的 HTTP 协议实现，不依赖 Java。仅提供后端，不打包上游前端或图片。默认 GD 绘制抽象背景，文字点选使用英文字母。

## 本地接入

从 Laravel 应用根目录执行，以下示例假定包位于 packages/chencongbao/tianai-captcha-php，使用项目指定的 PHP 版本。

```sh
composer config repositories.tianai path packages/chencongbao/tianai-captcha-php
composer require 'chencongbao/tianai-captcha-php:*@dev'
php artisan vendor:publish --tag=tianai-config
php artisan route:list --name=tianai
```

Composer 自动发现服务提供者。配置在 config/tianai.php，配置或路由有缓存时需重建。store 默认沿用应用缓存，需支持跨请求持久化和原子锁，多节点使用共享 Redis。不要在服务中使用 array 或 null 驱动。

原样使用[官方 tac-web.zip](https://gitee.com/dromara/tianai-captcha/releases/download/tianai-captcha-1.5.6/tac-web.zip) 内的 JS、CSS 和图片。沿用 SDK 默认 300 × 180 布局和 242px 拖动行程。配置请求地址即可。

| SDK 参数 | 默认地址 |
| --- | --- |
| requestCaptchaDataUrl | POST /captcha/gen?type=SLIDER |
| validCaptchaUrl | POST /captcha/check |

支持 SLIDER、ROTATE、CONCAT、WORD_IMAGE_CLICK、POW。生成时从 query 读取 type，省略时默认 SLIDER。校验接收 SDK 的 JSON，业务码 4001 时重新生成。校验成功将 validSuccess 回调中的 res.data.id 作为 captcha_token 随业务表单提交。它是新签发的一次性凭证，与生成时的题目 ID 不同。

## 业务端

控制器注入 Illuminate\Http\Request 和 Chencongbao\Tianai\Captcha。在实际业务操作前核销，示例仅允许滑块题。

```php
$input = $request->validate(['captcha_token' => ['required', 'string', 'size:48']]);
abort_unless($captcha->verify($input['captcha_token'], $request, 'SLIDER'), 422, '请重新验证');
```

- 服务端指定允许的类型。省略第三个参数会接受所有开启的类型，包括自动求解的 POW。可在 types 中关闭不用的类型。
- 题目默认 90 秒，同一来源答错也会消耗。凭证默认 120 秒，核销时即消耗，类型不符也需重做。两阶段都绑定 IP 和 User-Agent，需正确设置可信代理。未绑定账号或业务场景，多个入口共用时需另行隔离。默认两个接口共用 throttle:30,1。
- backgrounds 填本地可信 JPEG/PNG 绝对路径数组，建议 600 × 360。中文点选需 GD FreeType，font 指向可读的中文 TTF，alphabet 配置至少六个不同且字体覆盖的汉字。
- 增强风控在答案和基本轨迹校验通过后、签发凭证前执行。验证码不能代替身份验证、交易授权或业务限流。
- 移除时先撤销业务核销和界面调用，再移除 Composer 包并重建缓存。无需数据库迁移。

## 增强风控

配置项见 config/tianai.php 的 risk。上游 SDK 无须修改。规则由本包独立实现，评分为启发式信号，不代表作弊概率。

- 默认 enforce。observe 记录评分与重复指纹，不按评分拦截或累计失败。off 停用增强逻辑。两种模式均保留基础答案、事件、一次性核销和路由限流。改配置后重建配置缓存并重启常驻进程。升级前签发的旧题需刷新。
- 拖动题检查时间一致性、采样、路径长度、速度和加速度变化。点选题只用相对图片的点击坐标和时间间隔，不混用页面移动坐标。POW 单独校验计算结果，不做人机轨迹评分。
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
