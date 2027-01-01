<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminMedia;

use Composer\InstalledVersions;
use Dskripchenko\LaravelAdmin\Admin;
use Dskripchenko\LaravelAdmin\Permission\ItemPermission;
use Dskripchenko\LaravelAdmin\Permission\Middleware\AdminAccess;
use Dskripchenko\LaravelAdmin\Plugin\AdminPlugin;
use Dskripchenko\LaravelAdmin\Plugin\ProvidesApi;
use Dskripchenko\LaravelAdminMedia\Http\Controllers\UploadController;
use Dskripchenko\LaravelAdminMedia\Resources\MediaResource;

/**
 * The upload of the library is a controller of the panel's API, `media`, so it
 * sits behind the panel's sign-in and appears in its OpenAPI document.
 */
final class AdminMediaPlugin implements AdminPlugin, ProvidesApi
{
    public function name(): string
    {
        return 'media';
    }

    public function version(): string
    {
        return InstalledVersions::getPrettyVersion('dskripchenko/laravel-admin-media') ?? 'dev';
    }

    public function register(): void {}

    /**
     * `POST /api/admin/media/upload`, behind `admin.media.upload`.
     *
     * @return array<string, array<string, mixed>>
     */
    public function apiControllers(): array
    {
        return [
            'media' => [
                'controller' => UploadController::class,
                'actions' => [
                    'upload' => [
                        'method' => ['post'],
                        'middleware' => [AdminAccess::class.':admin.media.upload'],
                    ],
                ],
            ],
        ];
    }

    public function boot(Admin $admin): void
    {
        $admin->resources([MediaResource::class]);

        $admin->permissions(
            ItemPermission::group((string) __('Медиа'))
                ->addPermission('admin.media.view', (string) __('Просмотр библиотеки'))
                ->addPermission('admin.media.upload', (string) __('Загрузка'))
                ->addPermission('admin.media.update', (string) __('Редактирование (alt, title, focal)'))
                ->addPermission('admin.media.delete', (string) __('Удаление'))
                ->addPermission('admin.media.collections.manage', (string) __('Управление коллекциями')),
        );
    }
}
