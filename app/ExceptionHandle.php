<?php
/**
 * OneTool - 多平台云任务工具（ThinkPHP 6.0.12LTS）
 * 本文件为 OneTool 项目自有代码，遵循 MIT 许可证发布。
 * 完整协议见项目根目录 LICENSE-MIT 文件，适用范围见 NOTICE.md。
 */
namespace app;

use think\db\exception\DataNotFoundException;
use think\db\exception\ModelNotFoundException;
use think\exception\Handle;
use think\exception\HttpException;
use think\exception\HttpResponseException;
use think\exception\ValidateException;
use think\Response;
use Throwable;

/**
 * 应用异常处理类
 */
class ExceptionHandle extends Handle
{

    /**
     * 不需要记录信息（日志）的异常类列表
     * @var array
     */
    protected $ignoreReport = [
        HttpException::class,
        HttpResponseException::class,
        ModelNotFoundException::class,
        DataNotFoundException::class,
        ValidateException::class,
    ];


    /**
     * 记录异常信息（包括日志或者其它方式记录）
     *
     * @access public
     * @param  Throwable $exception
     * @return void
     */
    public function report(Throwable $exception): void
    {
        // 记录异常到文件便于排查
        try {
            $log = runtime_path() . 'log' . DIRECTORY_SEPARATOR . 'app_exception.log';
            $msg = '[' . date('Y-m-d H:i:s') . '] ' . get_class($exception) . ': ' . $exception->getMessage()
                . ' @ ' . $exception->getFile() . ':' . $exception->getLine() . "\n";
            @file_put_contents($log, $msg, FILE_APPEND);
        } catch (\Throwable $e) {
        }
        // 使用内置的方式记录异常日志
        parent::report($exception);
    }


    /**
     * Render an exception into an HTTP response.
     *
     * @access public
     * @param \think\Request   $request
     * @param Throwable $e
     * @return Response
     */
    public function render($request, Throwable $e): Response
    {
        // 添加自定义异常处理机制

        // 其他错误交给系统处理
        return parent::render($request, $e);
    }
}
