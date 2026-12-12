<?php
/**
 * OneTool - 多平台云任务工具（ThinkPHP 6.0.12LTS）
 * 本文件为 OneTool 项目自有代码，遵循 MIT 许可证发布。
 * 完整协议见项目根目录 LICENSE-MIT 文件，适用范围见 NOTICE.md。
 */
declare (strict_types = 1);

namespace app;

use think\Service;

/**
 * 应用服务类
 */
class AppService extends Service
{
    /**
     * 服务注册（框架钩子）
     *
     * @return mixed
     */
    public function register()
    {
        // 服务注册
    }

    /**
     * 服务启动（框架钩子）
     *
     * @return mixed
     */
    public function boot()
    {
        // 服务启动
    }
}
