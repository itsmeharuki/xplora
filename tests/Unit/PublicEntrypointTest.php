<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

class PublicEntrypointTest extends TestCase
{
    private string $fixtureDirectory;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fixtureDirectory = sys_get_temp_dir().'/xplora-entrypoint-'.bin2hex(random_bytes(8));
        mkdir($this->fixtureDirectory);
    }

    protected function tearDown(): void
    {
        $target = realpath($this->fixtureDirectory);
        $temporaryRoot = realpath(sys_get_temp_dir());
        $this->assertNotFalse($target);
        $this->assertNotFalse($temporaryRoot);
        $this->assertStringStartsWith($temporaryRoot.DIRECTORY_SEPARATOR.'xplora-entrypoint-', $target);
        $files = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($target, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST,
        );
        foreach ($files as $file) {
            if ($file->isDir() && ! $file->isLink()) {
                rmdir($file->getPathname());
            } else {
                if (! $file->isLink()) {
                    chmod($file->getPathname(), 0600);
                }
                unlink($file->getPathname());
            }
        }
        rmdir($target);
        parent::tearDown();
    }

    public function test_repository_root_passes_deep_routes_to_the_local_public_entrypoint(): void
    {
        $root = $this->makeCheckout('local');
        $this->writeFile($root.'/public/index.php', '<?php echo "local:".$_SERVER["REQUEST_URI"];');

        $this->assertSame(['status' => 200, 'body' => 'local:/admin/topics/68/edit?tab=lesson'], $this->request($root, '/admin/topics/68/edit?tab=lesson'));
        $this->assertSame(['status' => 200, 'body' => 'local:/profile'], $this->request($root, '/profile'));
    }

    public function test_hostinger_checkout_uses_the_active_release_after_root_generated_files_are_removed(): void
    {
        $root = $this->makeCheckout('domain/public_html');
        $this->writeFile(dirname($root).'/xplora/current/public/index.php', '<?php echo "production:".$_SERVER["REQUEST_URI"];');
        $this->writeFile($root.'/public/index.php', '<?php echo "wrong checkout";');

        $this->assertSame(['status' => 200, 'body' => 'production:/admin/terms'], $this->request($root, '/admin/terms'));
        $this->assertSame(['status' => 200, 'body' => 'production:/learn/term/topic'], $this->request($root, '/learn/term/topic'));
    }

    public function test_missing_document_root_assets_are_served_from_the_local_public_directory(): void
    {
        $root = $this->makeCheckout('local');
        $this->writeFile($root.'/public/index.php', '<?php echo "application";');
        $this->writeFile($root.'/public/build/assets/app-local.js', 'local bundle');

        $this->assertSame(['status' => 200, 'body' => 'local bundle'], $this->request($root, '/build/assets/app-local.js'));
        $this->assertSame(['status' => 404, 'body' => ''], $this->request($root, '/build/assets/missing.js'));
        $this->assertSame(['status' => 200, 'body' => ''], $this->request($root, '/build/assets/app-local.js', 'HEAD'));
        $this->assertSame(['status' => 405, 'body' => ''], $this->request($root, '/build/assets/app-local.js', 'POST'));
    }

    public function test_current_and_previous_release_assets_survive_a_hostinger_checkout_cleanup(): void
    {
        $root = $this->makeCheckout('domain/public_html');
        $this->writeFile(dirname($root).'/xplora/current/public/index.php', '<?php echo "application";');
        $this->writeFile(dirname($root).'/xplora/current/public/build/assets/app-current.js', 'current bundle');
        $this->writeFile(dirname($root).'/xplora/releases/previous/public/build/assets/app-previous.js', 'previous bundle');

        $this->assertSame(['status' => 200, 'body' => 'current bundle'], $this->request($root, '/build/assets/app-current.js'));
        $this->assertSame(['status' => 200, 'body' => 'previous bundle'], $this->request($root, '/build/assets/app-previous.js'));
    }

    public function test_private_paths_and_encoded_asset_traversal_are_denied(): void
    {
        $root = $this->makeCheckout('local');
        $this->writeFile($root.'/public/index.php', '<?php echo "application";');
        $this->writeFile($root.'/.env', 'private configuration');
        foreach (['/.env', '/config/app.php', '/vendor/autoload.php', '/build/assets/%2e%2e/%2e%2e/%2e%2e/.env'] as $path) {
            $this->assertSame(['status' => 403, 'body' => ''], $this->request($root, $path));
        }
    }

    public function test_git_checkout_cleanup_preserves_tracked_routing_and_release_asset_fallback(): void
    {
        $root = $this->makeCheckout('domain/public_html');
        copy(dirname(__DIR__, 2).'/.htaccess', $root.'/.htaccess');
        $this->writeFile($root.'/public/index.php', '<?php echo "checkout";');
        $this->writeFile(dirname($root).'/xplora/current/public/index.php', '<?php echo "production:".$_SERVER["REQUEST_URI"];');
        $this->writeFile(dirname($root).'/xplora/current/public/build/assets/app-current.js', 'current bundle');
        $this->writeFile($root.'/build/assets/app-current.js', 'generated document root copy');
        (new Process(['git', 'init', $root]))->mustRun();
        (new Process(['git', '-C', $root, 'add', 'index.php', '.htaccess', 'public/index.php']))->mustRun();

        $resolvedRoot = realpath($root);
        $this->assertNotFalse($resolvedRoot);
        $this->assertStringStartsWith(realpath($this->fixtureDirectory).DIRECTORY_SEPARATOR, $resolvedRoot);
        (new Process(['git', '-C', $resolvedRoot, 'clean', '-fdx']))->mustRun();

        $this->assertFileExists($root.'/index.php');
        $this->assertFileExists($root.'/.htaccess');
        $this->assertFileDoesNotExist($root.'/build/assets/app-current.js');
        $this->assertSame(['status' => 200, 'body' => 'production:/admin/topics'], $this->request($root, '/admin/topics'));
        $this->assertSame(['status' => 200, 'body' => 'current bundle'], $this->request($root, '/build/assets/app-current.js'));
    }

    public function test_incomplete_initial_deploy_returns_service_unavailable(): void
    {
        $root = $this->makeCheckout('empty');
        $this->assertSame(['status' => 503, 'body' => 'Application deployment is being prepared.'], $this->request($root, '/admin/topics'));
    }

    private function makeCheckout(string $path): string
    {
        $root = $this->fixtureDirectory.'/'.$path;
        mkdir($root, 0777, true);
        copy(dirname(__DIR__, 2).'/index.php', $root.'/index.php');

        return $root;
    }

    private function writeFile(string $path, string $contents): void
    {
        if (! is_dir(dirname($path))) {
            mkdir(dirname($path), 0777, true);
        }
        file_put_contents($path, $contents);
    }

    /** @return array{status: int, body: string} */
    private function request(string $root, string $uri, string $method = 'GET'): array
    {
        $probe = <<<'PHP'
ob_start();
register_shutdown_function(static function (): void {
    $body = ob_get_clean();
    echo json_encode(['status' => http_response_code() ?: 200, 'body' => $body], JSON_THROW_ON_ERROR);
});
$_SERVER['REQUEST_URI'] = $argv[2];
$_SERVER['REQUEST_METHOD'] = $argv[3];
require $argv[1];
PHP;
        $process = new Process([PHP_BINARY, '-r', $probe, $root.'/index.php', $uri, $method]);
        $process->mustRun();

        return json_decode($process->getOutput(), true, flags: JSON_THROW_ON_ERROR);
    }
}
