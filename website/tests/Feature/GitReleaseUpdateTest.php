<?php

namespace Tests\Feature;

use App\Support\GitReleaseUpdate;
use Illuminate\Support\Facades\File;
use RuntimeException;
use Tests\TestCase;

class GitReleaseUpdateTest extends TestCase
{
    private string $root;

    private string $public;

    private string $token;

    private string $state;

    private string $timeout;

    protected function setUp(): void
    {
        parent::setUp();
        $this->root = sys_get_temp_dir().'/yes-release-'.bin2hex(random_bytes(8));
        $this->public = $this->root.'/public_html';
        $this->token = str_repeat('b', 64);
        $id = str_repeat('a', 32);
        $this->state = $this->public.'/yesenterprise-app/storage/app/private/git-release-update/'.$id.'.json';
        $this->timeout = ini_get('max_execution_time');
        ini_set('max_execution_time', '1');
        $this->fixture('yesenterprise-app/.htaccess', "Require all denied\n");
        $this->fixture('.htaccess', file_get_contents(public_path('.htaccess')));
        $this->fixture('yesenterprise-app/.env', 'production environment fixture');
        $this->fixture('yesenterprise-app/storage/framework/.gitignore', '*');
        $this->fixture('media/uploads/owner.webp', 'owner image');
        $this->fixture('yesenterprise-app/storage/app/private/resume.pdf', 'private resume');
        $this->fixture('yesenterprise-app/git-release-update.json', json_encode(['id' => $id, 'token_hash' => hash('sha256', $this->token)]));
        $this->fixture('index.php', 'new release entry point');
        $this->fixture('showcase.css', 'new release styles');
        $this->fixture('yesenterprise-app/git-release-files.json', json_encode([
            'index.php' => hash('sha256', 'new release entry point'), 'showcase.css' => hash('sha256', 'new release styles'),
        ]));
    }

    protected function tearDown(): void
    {
        ini_set('max_execution_time', $this->timeout);
        File::deleteDirectory($this->root);
        parent::tearDown();
    }

    public function test_invalid_token_cannot_enter_maintenance(): void
    {
        try {
            $this->dispatch('begin', str_repeat('c', 64));
            $this->fail('Invalid release token accepted.');
        } catch (RuntimeException $error) {
            $this->assertSame('Invalid release authorization.', $error->getMessage());
        }
        $this->assertFileDoesNotExist($this->marker());
    }

    public function test_release_waits_for_drain_and_verifies_files_before_clearing_owned_maintenance(): void
    {
        $this->assertSame('draining', $this->dispatch('begin')['phase']);
        try {
            $this->dispatch('finish');
            $this->fail('Release reopened before draining.');
        } catch (RuntimeException $error) {
            $this->assertSame('Wait for active requests to drain.', $error->getMessage());
        }
        $this->drain();
        $this->fixture('showcase.css', 'old partial deployment');
        try {
            $this->dispatch('verify');
            $this->fail('Partial release accepted.');
        } catch (RuntimeException $error) {
            $this->assertStringContainsString('Deployed files do not match', $error->getMessage());
        }
        $this->assertFileExists($this->marker());
        $this->fixture('showcase.css', 'new release styles');
        $this->fixture('yesenterprise-app/bootstrap/cache/config.php', 'old config');
        $this->fixture('yesenterprise-app/bootstrap/cache/routes-v7.php', 'old routes');
        $this->assertSame('verified', $this->dispatch('verify')['phase']);
        $this->assertSame('finished', $this->dispatch('finish')['phase']);
        $this->assertFileDoesNotExist($this->marker());
        $this->assertFileDoesNotExist($this->public.'/yesenterprise-app/bootstrap/cache/config.php');
        $this->assertSame('finished', $this->dispatch('begin')['phase']);
        $this->assertFileDoesNotExist($this->marker());
    }

    public function test_owner_data_changes_block_reopening(): void
    {
        $this->dispatch('begin');
        $this->drain();
        $this->fixture('media/uploads/owner.webp', 'changed owner image');
        try {
            $this->dispatch('finish');
            $this->fail('Changed owner data accepted.');
        } catch (RuntimeException $error) {
            $this->assertSame('Environment or owner uploads changed during release.', $error->getMessage());
        }
        $this->assertFileExists($this->marker());
    }

    public function test_existing_or_replaced_maintenance_is_never_removed(): void
    {
        $this->fixture('yesenterprise-app/storage/framework/maintenance.php', 'another operation');
        try {
            $this->dispatch('begin');
            $this->fail('Existing maintenance overwritten.');
        } catch (RuntimeException $error) {
            $this->assertStringContainsString('Existing maintenance', $error->getMessage());
        }
        $this->assertSame('another operation', file_get_contents($this->marker()));
    }

    private function fixture(string $relative, string $content): void
    {
        $path = $this->public.'/'.$relative;
        File::ensureDirectoryExists(dirname($path));
        file_put_contents($path, $content);
    }

    private function dispatch(string $action, ?string $token = null): array
    {
        return (new GitReleaseUpdate($this->public))->dispatch($action, $token ?? $this->token);
    }

    private function drain(): void
    {
        $state = json_decode(file_get_contents($this->state), true);
        $state['ready_after'] = time() - 1;
        file_put_contents($this->state, json_encode($state));
    }

    private function marker(): string
    {
        return $this->public.'/yesenterprise-app/storage/framework/maintenance.php';
    }
}
