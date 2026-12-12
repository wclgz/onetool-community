# OneTool Community Edition

> 自主部署的多平台账号任务、会员配额与分站管理系统。

基于 [ThinkPHP 6](https://www.thinkphp.cn/) 构建，支持自建部署。提供第三方平台账号托管任务、会员/配额/代理售卖、卡密、余额充值、分站（站群）、易支付回调、Epic 周免通知、收款码合一等功能。

[![PHP](https://img.shields.io/badge/PHP-8.0--8.3-blue)](https://www.php.net/)
[![License](https://img.shields.io/badge/License-See%20NOTICE-orange.svg)](NOTICE.md)
[![ThinkPHP](https://img.shields.io/badge/ThinkPHP-6.0.12-orange)](https://www.thinkphp.cn/)

> ⚠️ **重要声明：本项目是原闭源商业项目的反编译（逆向）开源版本。**
>
> 本仓库源码并非原作者的官方开源发布，而是通过对原项目进行反编译/逆向分析得到，并在此基础上做了开源化改造：移除授权与后门逻辑、修复安全漏洞、恢复完整可自部署能力。
>
> - 原项目的知识产权归属、原始许可协议无法确认；
> - 本仓库对**第三方代码与素材**（含 Codebase UI 等商用模板）不主张所有权，其权利仍归原权利人；
> - 反编译产物可能存在权利瑕疵，**使用、修改与再分发请自行评估法律风险并承担相应责任**；
> - 建议仅用于学习与研究，商用前必须自行取得原项目及第三方素材权利人的授权。

---

## 目录

- [功能特性](#功能特性)
- [技术栈](#技术栈)
- [环境要求](#环境要求)
- [快速开始](#快速开始)
- [功能与外部服务边界](#功能与外部服务边界)
- [安全设计](#安全设计)
- [项目结构](#项目结构)
- [验证状态](#验证状态)
- [常见问题](#常见问题)
- [许可证与第三方声明](#许可证与第三方声明)
- [免责声明](#免责声明)

---

## 功能特性

### 账号任务

| 平台 | 说明 |
| --- | --- |
| 哔哩哔哩 | 漫画签到、每日礼包、双端心跳、扫码/账密登录 |
| 网易云音乐 | 每日签到、每日登录、音乐人任务、合伙人评分、听歌打卡 |
| 百度贴吧 | 贴吧签到、点赞/说/回复配置 |
| 爱奇艺 | 会员签到、积分任务 |
| 米游社 | 米游币、社区任务 |
| 小黑盒 | 每日任务 |
| 小米运动（步数） | 步数任务 |
| QQ | 签到与代挂（代挂需自建协议服务） |
| Epic | 每周免费游戏邮件通知（非账号任务） |

### 站点业务

- 会员（VIP）：余额购买、在线支付购买、卡密激活
- 配额：余额/在线支付/卡密
- 代理等级：余额/在线支付/卡密
- 余额充值：在线支付
- 卡密：后台生成、用户激活、重复使用拒绝
- 分站（站群）：购买/后台开通独立站点，独立配置表与 cronkey
- 支付：易支付（Epay）下单与回调；支付宝官方 SDK 暂未接入
- Epic 每周免费游戏邮件通知

### 其他

- 收款码合一（支付宝 / QQ / 微信二维码识别合成）
- 抖音视频链接解析

---

## 技术栈

- 后端：[ThinkPHP 6.0.12](https://www.thinkphp.cn/)（多应用模式）
- 数据库：MySQL 5.7+ / MariaDB 10+
- 前端：Bootstrap 5（Codebase UI）、jQuery、DataTables、wangEditor、CKEditor
- 扩展：Guzzle、PHPMailer、Zxing（二维码识别）、支付宝 SDK

---

## 环境要求

| 组件 | 要求 |
| --- | --- |
| PHP | 8.0 – 8.3（**不支持 PHP 8.4**，旧版框架会产生弃用错误） |
| PHP 扩展 | curl、openssl、mbstring、dom、gd、zip、json、pdo_mysql、mysqli（安装器使用） |
| 数据库 | MySQL 5.7+ / MariaDB 10+，utf8mb4 |
| Web 服务器 | Nginx + PHP-FPM（推荐）；Apache 需自行配置重写规则，仓库未附 `.htaccess` |

---

## 快速开始

### 1. 获取源码

```bash
git clone https://github.com/wclgz/onetool-community.git
cd onetool-community
```

> 仓库已包含完整 `vendor/` 与静态资源，无需 `composer install`。
>
> 生产环境请使用 HTTPS 域名部署：支付回调、QQ 登录等外部服务通常要求公网可访问的 HTTPS 地址。

### 2. 配置 Web 服务器

将站点根目录指向 `public/`。Nginx 示例：

```nginx
server {
    listen 80;
    server_name your-domain.com;
    root /path/to/onetool-community/public;
    client_max_body_size 20m;
    index index.php;

    location / {
        try_files $uri $uri/ /index.php?s=$uri&$args;
    }

    # 禁止直接下载 SQL 等敏感文件（如分站模板 site.sql）
    location ~* \.(sql|bak|log)$ {
        deny all;
    }

    location ~ \.php$ {
        include snippets/fastcgi-php.conf;
        fastcgi_pass unix:/run/php/php8.0-fpm.sock;
        fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
        include fastcgi_params;
    }
}
```

### 3. 创建数据库

```sql
CREATE DATABASE onetool CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'onetool'@'localhost' IDENTIFIED BY '请改成强密码';
GRANT ALL ON onetool.* TO 'onetool'@'localhost';
FLUSH PRIVILEGES;
```

### 4. 运行安装向导

先确保以下目录对 PHP-FPM 运行用户可写（安装器要写 `config/`，运行时要写 `runtime/` 与上传目录），例如：

```bash
chown -R www-data:www-data config runtime public/static/uploads
```

然后用**最终访问域名**打开 `https://your-domain.com/install`，填写数据库信息与管理员账号。安装器会把当前访问域名（Host）记录为主站域名，之后用其他域名或 IP 访问会提示「此站点未开通」，所以不要用 IP 或临时域名安装后再换域名。

安装器会：

- 创建数据表并写入初始数据
- 随机生成每个站点的 `cronkey`
- 生成独立的凭据加密密钥 `config/CredentialKey.php`（不纳入 Git）

**安装完成后删除安装目录：**

```bash
rm -rf app/install
```

### 5. 配置定时任务

每个平台有各自的调度接口，都需要每分钟触发一次。后台「系统设置 → 任务监控」可查看当前站点的 `cronkey` 和各接口地址，把下面 9 行加入 crontab（域名换成站点自己的域名，不要用 `127.0.0.1`，站点按域名识别主站/分站）：

```cron
* * * * * curl -s --max-time 50 "https://your-domain.com/cron/netease?cronkey=你的cronkey" > /dev/null 2>&1
* * * * * curl -s --max-time 50 "https://your-domain.com/cron/bilibili?cronkey=你的cronkey" > /dev/null 2>&1
* * * * * curl -s --max-time 50 "https://your-domain.com/cron/sport?cronkey=你的cronkey" > /dev/null 2>&1
* * * * * curl -s --max-time 50 "https://your-domain.com/cron/tieba?cronkey=你的cronkey" > /dev/null 2>&1
* * * * * curl -s --max-time 50 "https://your-domain.com/cron/iqiyi?cronkey=你的cronkey" > /dev/null 2>&1
* * * * * curl -s --max-time 50 "https://your-domain.com/cron/qq?cronkey=你的cronkey" > /dev/null 2>&1
* * * * * curl -s --max-time 50 "https://your-domain.com/cron/mihoyo?cronkey=你的cronkey" > /dev/null 2>&1
* * * * * curl -s --max-time 50 "https://your-domain.com/cron/epic?cronkey=你的cronkey" > /dev/null 2>&1
* * * * * curl -s --max-time 50 "https://your-domain.com/cron/heybox?cronkey=你的cronkey" > /dev/null 2>&1
```

> 后台另有一个标为「实验性功能」的 `cron/task` 接口，它只调度小黑盒任务，与上面的 `cron/heybox` 重复，二选一即可，不要同时启用，避免重复调度。
>
> 分站（站群）的每个站点域名和 `cronkey` 都独立，需要按分站域名再各加一遍上面的 9 行。

### 6. 安装后配置

- 商品价格：后台 → 支付配置 → VIP/配额/代理/分站价格
- 易支付商户：后台 → 支付配置 → 支付接口（`epay_id` / `epay_key` / `epay_url`）
- 邮件 SMTP：后台 → 系统设置 → 邮箱信息（找回密码、账号失效通知依赖）
- 任务监控：后台 → 系统设置 → 任务监控


---

## 功能与外部服务边界

| 功能 | 状态 |
| --- | --- |
| 账号任务（签到/心跳等） | 可用，但依赖第三方平台接口，可能限流、改版或要求验证码 |
| 易支付（Epay） | 可用，需真实商户配置验收 |
| 支付宝官方发货 | **未实现**，下单入口已禁用 |
| QQ 登录 / OAuth | 需**另行部署**对应 HTTPS 协议服务，仓库不含服务端 |
| QQ 代挂 | 需自建协议服务并配置 `sys.dg_api` 等 |
| 邮件通知 | 需配置真实 SMTP 后验收 |

> 第三方平台接口不属于本项目可控范围，不保证任何账号长期可用；请及时更新登录态与平台适配代码。

---

## 安全设计

- 第三方账号敏感字段使用 **AES-256-GCM** 加密，密钥由安装器随机生成并写入 `config/CredentialKey.php`（Git 忽略，严禁入库）。
- 调度 URL 使用**一次性、短期、绑定站点与任务**的令牌，不含 Cookie、密码或 runkey。
- 支付回调校验 **签名、金额、商户号、站点、商品、订单归属**，重复通知幂等，发货失败回滚订单状态。
- 登录 **Session 固定化防护 + 失败限流**（连续错误后冷却），统一错误提示不泄露账号是否存在。
- 写操作 **CSRF 防护**；模板输出默认 HTML 转义；公告富文本白名单过滤（移除脚本/事件/危险链接）。
- 上传校验 **类型、大小、真实图片内容**；临时解码文件位于 `public` 之外并即时删除。
- 更新包解压 **Zip Slip 防护**（拒绝 `../`、绝对路径、盘符、符号链接、数量/大小上限），只解压到运行时目录。
- 反序列化禁止类实例化（`allowed_classes => false`）。
- 越权防护：账号/任务/日志/订单操作均校验 `uid + zid`（站点）归属。

---

## 项目结构

```text
app/
  admin/        后台应用（控制器/模型/视图/路由）
  index/        前台应用（控制台/商城/任务/登录注册）
  cron/         任务调度应用（token 鉴权执行）
  install/      安装向导（安装后应删除）
  command/      CLI 任务执行器
  middleware/   中间件（登录/权限/AJAX/CSRF/站点配置加载）
  service/      服务层（凭据加密/代购/HTML 过滤/调度令牌）
config/         框架与站点配置
extend/         平台协议库、易支付/支付宝 SDK、二维码库、PHPMailer
public/         Web 根目录（静态资源 + 入口）
runtime/        运行缓存（Git 忽略）
vendor/         Composer 依赖（已随仓库提供）
```

---

## 备份提醒

备份时数据库之外，务必同时备份 `config/Db.php` 与 `config/CredentialKey.php`。其中 `CredentialKey.php` 是第三方账号凭据的加密密钥，丢失后已入库的账号凭据将无法解密，只能让用户重新登录绑定。

---

## 验证状态

项目经过多轮浏览器回归与真实服务器部署验证，核心闭环（安装、登录、余额购买、支付回调发货、卡密、分站、上传校验、Zip Slip、越权与限流）均已实测通过。

**未验证、需部署方自行验收**：真实商户付款、真实邮件投递、真实第三方账号登录与长期任务、QQ 登录/OAuth/代购外部服务、HTTPS 域名生产环境。


---

## 常见问题

**Q：访问首页提示“此站点未开通”**
A：数据库 `cloud_weblist` 中没有与当前访问域名匹配的记录。确认安装时使用的域名（含端口）与访问域名一致。

**Q：任务不执行**
A：① crontab 里 9 个平台接口是否都加了、cronkey 是否与后台「任务监控」一致；② cron 用的域名是否是站点自己的域名（用 `127.0.0.1` 或其他域名会识别错站点）；③ 账号是否有可用配额、登录态是否失效；④ 手动访问一次对应接口看返回，`CronKey Access Denied` 说明 cronkey 不对，「此站点未开通」说明域名不对。

**Q：静态资源 404**
A：确认 Nginx root 指向 `public/`，且 `public/static` 存在。

**Q：支付回调失败**
A：确认易支付商户配置正确，回调地址（`/index/epay/{shop}_Notify`）可被支付平台访问。

**Q：注册需要验证码，邮件收不到**
A：找回密码依赖 SMTP；未配置 SMTP 时不会发送。注册验证码为图形验证码，不依赖邮件。

---

## 许可证与第三方声明

本仓库**不是**一个整体以 MIT 许可证发布的项目，完整说明见 [NOTICE.md](NOTICE.md)，概要如下：

- [MIT 许可证](LICENSE-MIT) **仅适用于反编译后由本仓库进行的自研改动与新增代码**，不覆盖原闭源项目代码，也不覆盖任何第三方代码与素材。
- 原闭源项目的权利归属与原始许可不明，其代码并非本仓库可以合法再授权的内容。
- 第三方代码与素材（ThinkPHP、Guzzle、PHPMailer、支付宝 SDK、Zxing、Codebase UI 等）保留其原始许可，具体以各组件随附的许可声明为准。
- Codebase UI 等商用模板需要部署方持有有效授权；没有授权时**不得公开再分发**对应素材。

---

## 免责声明

本项目是原闭源项目的**反编译开源版本**，仅供学习与技术交流。

- 使用本软件托管第三方平台账号、开展收费业务或自动化操作，可能违反相关平台的服务条款或当地法律法规；
- 反编译产物可能存在知识产权瑕疵，分发、修改与商用可能面临来自原项目或第三方素材权利人的主张；
- 使用者须自行承担全部责任，本仓库维护者不承担任何因使用本项目产生的直接或间接后果。
