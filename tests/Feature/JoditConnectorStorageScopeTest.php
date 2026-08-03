<?php

namespace Nasirkhan\LaravelJodit\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Nasirkhan\LaravelJodit\Support\StorageScope;
use Nasirkhan\LaravelJodit\Tests\TestCase;
use Orchestra\Testbench\Factories\UserFactory;

class JoditConnectorStorageScopeTest extends TestCase
{
    use RefreshDatabase;

    private $user;

    protected function setUp(): void
    {
        parent::setUp();

        config(['jodit.require_storage_scope' => true]);
        Storage::fake('public');
        Storage::fake('s3');

        $this->user = UserFactory::new()->create();
    }

    protected function defineRoutes($router): void
    {
        $router->get('/login', fn () => response('Login', 200))->name('login');
    }

    public function test_scope_is_required_and_tampering_is_rejected(): void
    {
        $this->actingAs($this->user)
            ->post(route('jodit.connector'), ['action' => 'files'])
            ->assertStatus(403);

        $scope = StorageScope::issue('public', 'uploads/sales');

        $this->actingAs($this->user)
            ->post(route('jodit.connector'), [
                'action' => 'files',
                'storage_scope' => $scope.'tampered',
            ])
            ->assertStatus(403);
    }

    public function test_scopes_isolate_fields_on_different_disks_and_base_paths(): void
    {
        $publicScope = StorageScope::issue('public', 'uploads/sales');
        $s3Scope = StorageScope::issue('s3', 'images/demo-app');

        $this->actingAs($this->user)
            ->post(route('jodit.connector'), [
                'action' => 'upload',
                'storage_scope' => $publicScope,
                'files' => [UploadedFile::fake()->image('sales.jpg')],
            ])
            ->assertOk();

        $this->actingAs($this->user)
            ->post(route('jodit.connector'), [
                'action' => 'upload',
                'storage_scope' => $s3Scope,
                'files' => [UploadedFile::fake()->image('demo.jpg')],
            ])
            ->assertOk();

        $this->assertNotEmpty(Storage::disk('public')->allFiles('uploads/sales'));
        $this->assertSame([], Storage::disk('public')->allFiles('images/demo-app'));
        $this->assertNotEmpty(Storage::disk('s3')->allFiles('images/demo-app'));
        $this->assertSame([], Storage::disk('s3')->allFiles('uploads/sales'));
    }

    public function test_signed_scope_wins_over_forged_request_configuration(): void
    {
        Storage::disk('public')->put('uploads/sales/allowed.txt', 'allowed');
        Storage::disk('s3')->put('stolen/secret.txt', 'secret');

        $response = $this->actingAs($this->user)
            ->post(route('jodit.connector'), [
                'action' => 'files',
                'storage_scope' => StorageScope::issue('public', 'uploads/sales'),
                'disk' => 's3',
                'base_path' => 'stolen',
                'directory' => '../../stolen',
            ])
            ->assertOk();

        $this->assertSame('allowed.txt', $response->json('data.sources.0.files.0.file'));
        $this->assertSame('/', $response->json('data.sources.0.path'));
    }

    public function test_browser_cannot_navigate_above_scope_root(): void
    {
        $scope = StorageScope::issue('public', 'uploads/sales');
        Storage::disk('public')->makeDirectory('uploads/sales/images/originals');

        $root = $this->actingAs($this->user)
            ->post(route('jodit.connector'), [
                'action' => 'folders',
                'storage_scope' => $scope,
            ])
            ->assertOk();

        $this->assertNotContains('..', $root->json('data.sources.0.folders'));

        $nested = $this->actingAs($this->user)
            ->post(route('jodit.connector'), [
                'action' => 'folders',
                'storage_scope' => $scope,
                'path' => '/images/',
            ])
            ->assertOk();

        $this->assertSame('images', $nested->json('data.sources.0.path'));
        $this->assertSame('..', $nested->json('data.sources.0.folders.0'));
    }

    public function test_traversal_is_rejected_for_paths_and_names(): void
    {
        $scope = StorageScope::issue('public', 'uploads/sales');
        Storage::disk('public')->put('uploads/outside/secret.txt', 'secret');
        Storage::disk('public')->put('uploads/sales/file.txt', 'file');

        $attempts = [
            ['action' => 'files', 'path' => '/../outside'],
            ['action' => 'files', 'path' => '/%2e%2e/outside'],
            ['action' => 'files', 'path' => '..\\outside'],
            ['action' => 'fileRemove', 'path' => '/', 'name' => '../secret.txt'],
            ['action' => 'fileRename', 'path' => '/', 'name' => 'file.txt', 'newname' => '..\\secret.txt'],
            ['action' => 'fileMove', 'from' => '../outside/secret.txt', 'path' => '/'],
            ['action' => 'fileMove', 'from' => 'file.txt', 'path' => '/../outside'],
            ['action' => 'fileMove', 'path' => '/', 'name' => 'file.txt', 'newpath' => '..\\outside'],
            ['action' => 'folderCreate', 'path' => '/', 'name' => '../outside'],
            ['action' => 'imageResize', 'path' => '/', 'name' => '../secret.png', 'width' => 10],
            ['action' => 'imageCrop', 'path' => '/', 'name' => '..\\secret.png', 'width' => 10, 'height' => 10],
        ];

        foreach ($attempts as $attempt) {
            $this->actingAs($this->user)
                ->post(route('jodit.connector'), $attempt + ['storage_scope' => $scope])
                ->assertStatus(400);
        }

        $this->actingAs($this->user)
            ->post(route('jodit.connector'), [
                'action' => 'upload',
                'storage_scope' => $scope,
                'path' => '/../outside',
                'files' => [UploadedFile::fake()->image('escape.jpg')],
            ])
            ->assertStatus(400);

        Storage::disk('public')->assertExists('uploads/outside/secret.txt');
        Storage::disk('public')->assertExists('uploads/sales/file.txt');
    }

    public function test_scope_resolution_preserves_directory_and_user_directory_behavior(): void
    {
        $directoryScope = StorageScope::decode(StorageScope::issue('public', null, 'articles'));
        $basePathScope = StorageScope::decode(StorageScope::issue('public', 'custom/root', 'ignored'));

        $this->assertSame('uploads/articles', $directoryScope['base_path']);
        $this->assertSame('custom/root', $basePathScope['base_path']);

        config(['jodit.user_directory' => true]);
        $this->actingAs($this->user);

        $userScope = StorageScope::decode(StorageScope::issue('public', 'custom/root'));

        $this->assertSame('custom/root/users/'.$this->user->getKey(), $userScope['base_path']);
    }
}
