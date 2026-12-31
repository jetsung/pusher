# pusher

APP 推送通知

## 支持平台

| 状态     | **国内**平台         | 官网                                                                                                             | 文档 | 案例                                       | 备注                                                                   |
| :------- | :------------------- | :--------------------------------------------------------------------------------------------------------------- | :--- | :----------------------------------------- | :--------------------------------------------------------------------- |
| ✔ **荐** | **Bark**             | [https://day.app/2021/06/barkfaq/](https://day.app/2021/06/barkfaq/)                                             | -    | [cases](tests/Channels/BarkTest.php)       | 仅支持 `iOS`                                                           |
| ✔ **荐** | **Chanify**          | [https://www.chanify.net/](https://www.chanify.net/)                                                             | -    | [cases](tests/Channels/ChanifyTest.php)    | 仅支持 `iOS`                                                           |
| ✔ **荐** | **钉钉群机器人**     | [https://open.dingtalk.com/](https://open.dingtalk.com/document/robots/customize-robot-security-settings)        | -    | [cases](tests/Channels/DingtalkTest.php)   |
| ✔ **荐** | **飞书群机器人**     | [https://open.feishu.cn/](https://www.feishu.cn/hc/zh-CN/articles/360024984973)                                  | -    | [cases](tests/Channels/FeishuTest.php)     |
| ✔ **荐** | **电子邮件**         | [https://github.com/phpmailer/phpmailer](https://github.com/phpmailer/phpmailer)                                 | -    | [cases](tests/Channels/MailerTest.php)     | SMTP 地址支持 `smtp://host[:port]` / `smtps://` / `smtp+starttls://`（无前缀按端口推断），收件人支持逗号/分号分隔批量解析 |
| ✔        | **PushMe**           | [https://push.i-i.me/](https://push.i-i.me/)                                                                     | [文档](https://push.i-i.me/docs/index) | [cases](tests/Channels/PushMeTest.php)     | 凭据 `push_key` 或临时 `temp_key`（至少其一）；支持自建服务器 |
| ✔        | **PushPlus**         | [https://www.pushplus.plus/doc](https://www.pushplus.plus/)                                                      | -    | [cases](tests/Channels/PushPlusTest.php)   |
| ✔        | **QQ 频道机器人**    | [https://bot.q.qq.com/wiki/](https://bot.q.qq.com/wiki/develop/api/openapi/message/post_messages.html)           | -    | [cases](tests/Channels/QQBotTest.php)      |
| ✔        | **Server酱 Max**     | [https://max.ft07.com/](https://max.ft07.com/)                                                                   | [文档](https://doc.max.ft07.com/api/) | [cases](tests/Channels/ServerChanMaxTest.php) | 从环境变量 `SERVERCHAN_TOKEN` 读取 Key（**BREAKING**: 已移除 PushDeer 与旧版 Server酱 渠道，不兼容 SCT/SC3/PushDeer） |
| ✔        | **Showdoc**          | [https://push.showdoc.com.cn/](https://push.showdoc.com.cn/)                                                     | -    | [cases](tests/Channels/ShowdocTest.php)    |
| ✔        | **Webhook**          | -                                                                                                                | -    | [cases](tests/Channels/WebhookTest.php)    | 三种变体 `Webhook`（POST JSON）/ `WebhookForm`（POST 表单）/ `WebhookGet`（GET 查询串）；`params` 映射支持 `{title}`/`{message}`/`{message_b64}` 占位符（**BREAKING**: 成功判定收紧为仅看 HTTP 状态码） |
| ✔ **荐** | **企业微信群机器人** | [https://developer.work.weixin.qq.com](https://developer.work.weixin.qq.com/document/path/91770?notreplace=true) | -    | [cases](tests/Channels/WeComTest.php)      |
| ✔        | **WxPusher**         | [https://wxpusher.zjiecode.com/](https://wxpusher.zjiecode.com/)                                                 | -    | [cases](tests/Channels/WxPusherTest.php)   |
| ✔        | **息知**             | [https://xz.qqoq.net/](https://xz.qqoq.net/)                                                                     | -    | [cases](tests/Channels/XizhiTest.php)      |

| 状态     | **国外**平台   | 官网                                                                                    | 文档 | 案例                                       | 备注                                                                                   |
| :------- | :------------- | :-------------------------------------------------------------------------------------- | :--- | :----------------------------------------- | :------------------------------------------------------------------------------------- |
| ✔        | **Pushsafer**  | [https://www.pushsafer.com/](https://www.pushsafer.com/en/pushapi#api-message)          | -    | [cases](tests/Channels/PushsaferTest.php)  |
| ✔        | **Techulus**   | [https://push.techulus.com/](https://docs.push.techulus.com/api-documentation)          | -    | [cases](tests/Channels/TechulusTest.php)   | (付费)
| ✔ **荐** | **Telegram**   | [https://core.telegram.org/bots/](https://core.telegram.org/bots/api#sendmessage)       | -    | [cases](tests/Channels/TelegramTest.php)   |创建[Bot](https://t.me/BotFather)后，将Bot添加至群组或频道，再添加[获取ChatId的机器人进群组](https://t.me/getmyid_bot)(可移除)，即可获得`ChatId`|
| ✔        | **PushBack**   | [https://pushback.io/](https://pushback.io/docs/getting-started)                        | -    | [cases](tests/Channels/PushBackTest.php)   | (100条信息)
| ✔        | **Pushover**   | [https://pushover.net/](https://pushover.net/api#messages)                              | -    | [cases](tests/Channels/PushoverTest.php)   | (付费，试用期 30 天)                                                                   |
| ✔        | **Pushbullet** | [https://www.pushbullet.com/](https://docs.pushbullet.com/#create-push)                 | -    | [cases](tests/Channels/PushbulletTest.php) | 不支持 `iOS`。小米手机无法正常接收，但 Chrome 插件可用，长时间不登录账号，功能会失效。 |
| ✔        | **Zulip Chat** | [https://zulip.com/](https://zulip.com/api/send-message)                                | -    | [cases](tests/Channels/ZulipTest.php)      | **可[自建](https://zulip.readthedocs.io/en/stable/production/install.html)**           |

## 检测状态

> 基于 2026-12-30 使用 `.env` 真实凭据的全量推送测试（113 用例）。

-   **检测通过**: Bark（标准推送）、电子邮件（HTML 邮件）、Webhook（POST JSON / GET）
-   **检测不通过**（凭据或配置问题，更新 `.env` 后可重测）:
    -   Chanify、Pushbullet、Zulip — 401 凭据无效
    -   飞书群机器人 — Token 或签名无效
    -   PushPlus — 账户未实名认证
    -   PushBack — 服务端拒绝
    -   Bark 自定义 URL — 配置的地址无法解析（标准推送正常）
    -   电子邮件（大网页 HTML）— 疑似 SMTP 服务器对大邮件限制
-   **平台适配问题**:
    -   QQ 频道机器人 — 平台已禁用固定 Token 鉴权，渠道需适配 AccessToken
-   **未检测**（未配置凭据，测试跳过）:
    -   钉钉群机器人、Pushover、Pushsafer、Showdoc、Techulus、WxPusher、息知、企业微信群机器人
    -   Telegram — 未填 `TELEGRAM_CHAT_ID`
    -   Server酱 Max — 仅单元测试覆盖，未真实推送

**TODO:**
>

## 环境

-   **PHP**: `"^8.2"`

## 使用

-   https://packagist.org/packages/jetsung/pusher

```bash
# 主线版
composer require jetsung/pusher:dev-main
```

## 仓库镜像

- https://git.jetsung.com/idev/pusher
- https://framagit.org/idev/pusher
- https://gitcode.com/idev/pusher
- https://github.com/idevsig/pusher
