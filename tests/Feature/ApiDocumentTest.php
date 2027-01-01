<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminMedia\Tests\Feature;

use Dskripchenko\LaravelAdmin\Http\AdminApi;
use Dskripchenko\LaravelAdmin\Testing\Concerns\ActsAsAdmin;
use Dskripchenko\LaravelAdminMedia\AdminMediaPlugin;
use Dskripchenko\LaravelAdminMedia\Tests\TestCase;
use Dskripchenko\LaravelApi\Services\Linter\LintIssue;
use Dskripchenko\LaravelApi\Services\Linter\OpenApiLinter;
use Illuminate\Http\UploadedFile;

/**
 * The upload is a controller of the panel's API, so the panel's sign-in guards
 * it and its OpenAPI document lists it.
 */
final class ApiDocumentTest extends TestCase
{
    use ActsAsAdmin;

    /** @return array<string, mixed> */
    private function spec(): array
    {
        AdminApi::clearCache();

        return json_decode(json_encode(AdminApi::getOpenApiConfig('admin'), JSON_THROW_ON_ERROR), true, 512, JSON_THROW_ON_ERROR);
    }

    public function test_the_plugin_hands_the_panel_the_upload(): void
    {
        $controllers = (new AdminMediaPlugin)->apiControllers();

        $this->assertSame(['media'], array_keys($controllers));
        $this->assertSame(['upload'], array_keys($controllers['media']['actions']));
        $this->assertArrayHasKey('media', AdminApi::getPreparedMethods()['controllers']);
    }

    public function test_the_document_lists_the_upload_behind_the_panel_session(): void
    {
        $post = $this->spec()['paths']['/admin/media/upload']['post'];

        $this->assertSame([['AdminSession' => []]], $post['security']);
        $body = array_values($post['requestBody']['content'])[0]['schema'];
        $this->assertSame(
            ['file', 'collection', 'responsive_set', 'alt', 'title', 'description', 'tags'],
            array_keys($body['properties']),
        );
        $this->assertSame(['file'], $body['required']);
    }

    public function test_the_linter_finds_nothing_to_say(): void
    {
        AdminApi::clearCache();

        $issues = (new OpenApiLinter)->lintVersionList(['admin' => AdminApi::class]);

        $this->assertSame([], array_map(
            static fn (LintIssue $i): string => "{$i->severity} {$i->rule} {$i->where}: {$i->message}",
            $issues,
        ));
    }

    public function test_a_person_with_the_permission_uploads_a_file(): void
    {
        $this->actingAsAdmin(permissions: ['admin.media.upload']);

        $this->postJson('/api/admin/media/upload', ['file' => UploadedFile::fake()->image('cover.png', 40, 30)])
            ->assertOk()
            ->assertJsonPath('payload.media.title', 'cover.png');
    }

    public function test_a_person_without_the_permission_is_refused(): void
    {
        $this->actingAsAdmin(permissions: ['admin.media.view']);

        $this->postJson('/api/admin/media/upload', ['file' => UploadedFile::fake()->image('cover.png')])->assertForbidden();
    }

    public function test_a_guest_is_not_let_in(): void
    {
        $this->postJson('/api/admin/media/upload')->assertUnauthorized();
    }

    public function test_the_route_of_the_old_path_is_gone(): void
    {
        $this->actingAsSuperAdmin();

        $this->postJson('/api/admin/media/library/upload', ['file' => UploadedFile::fake()->image('cover.png')])->assertNotFound();
    }
}
