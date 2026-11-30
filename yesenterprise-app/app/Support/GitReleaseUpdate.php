<?php

namespace App\Support;

use RuntimeException;

final class GitReleaseUpdate
{
    private string $app;

    private string $directory;

    private array $release;

    public function __construct(private readonly string $public)
    {
        $this->app = $public.'/yesenterprise-app';
        $this->directory = $this->app.'/storage/app/private/git-release-update';
        $this->release = json_decode($this->read($this->app.'/git-release-update.json'), true, 512, JSON_THROW_ON_ERROR);
        if (basename($public) !== 'public_html' || is_link($public) || is_link($this->app)
            || trim($this->read($this->app.'/.htaccess')) !== 'Require all denied'
            || ! str_contains($this->read($public.'/.htaccess'), 'RewriteRule ^yesenterprise-app(?:/|$) - [F,L,NC]')
            || ! preg_match('/^[a-f0-9]{32}$/D', $this->release['id'] ?? '')) {
            throw new RuntimeException('A protected production layout is required.');
        }
    }

    public function dispatch(string $action, string $token): array
    {
        if (! preg_match('/^[a-f0-9]{64}$/D', $token)
            || ! hash_equals($this->release['token_hash'], hash('sha256', $token))
            || ! in_array($action, ['begin', 'status', 'verify', 'finish'], true)) {
            throw new RuntimeException('Invalid release authorization.');
        }
        $this->noLinks($this->directory);
        if (! is_dir($this->directory) && ! mkdir($this->directory, 0700, true)) {
            throw new RuntimeException('Could not create private release state.');
        }
        $lockPath = $this->directory.'/update.lock';
        $this->noLinks($lockPath);
        $lock = fopen($lockPath, 'c');
        if ($lock === false || ! flock($lock, LOCK_EX | LOCK_NB)) {
            throw new RuntimeException('Another release operation is running.');
        }
        try {
            $path = $this->directory.'/'.$this->release['id'].'.json';
            $state = is_file($path) ? json_decode($this->read($path), true, 512, JSON_THROW_ON_ERROR) : null;
            if (($state['phase'] ?? '') === 'finished') {
                return ['phase' => 'finished'];
            }
            if (($state['phase'] ?? '') === 'finishing' && ! is_file($this->app.'/storage/framework/maintenance.php')) {
                $state['phase'] = 'finished';
                $this->write($path, json_encode($state, JSON_THROW_ON_ERROR));

                return ['phase' => 'finished'];
            }
            if ($action === 'begin' && $state === null) {
                $timeout = (int) ini_get('max_execution_time');
                if ($timeout < 1 || $timeout > 600 || is_file($this->app.'/storage/framework/maintenance.php')
                    || is_file($this->app.'/storage/framework/down')) {
                    throw new RuntimeException('Existing maintenance or unbounded request lifetime requires operator review.');
                }
                $state = ['phase' => 'draining', 'ready_after' => time() + max(30, $timeout),
                    'environment' => hash('sha256', $this->read($this->app.'/.env')), 'uploads' => $this->uploads(), 'verified' => 0];
                $this->write($path, json_encode($state, JSON_THROW_ON_ERROR));
                $this->write($this->app.'/storage/framework/maintenance.php', $this->marker());
            }
            if ($state === null) {
                throw new RuntimeException('Begin maintenance before continuing.');
            }
            if ($this->read($this->app.'/storage/framework/maintenance.php') !== $this->marker()) {
                throw new RuntimeException('The release maintenance marker changed.');
            }
            if ($action === 'verify' || $action === 'finish') {
                if (time() < $state['ready_after']) {
                    throw new RuntimeException('Wait for active requests to drain.');
                }
                if (hash('sha256', $this->read($this->app.'/.env')) !== $state['environment'] || $this->uploads() !== $state['uploads']) {
                    throw new RuntimeException('Environment or owner uploads changed during release.');
                }
                $files = json_decode($this->read($this->app.'/git-release-files.json'), true, 512, JSON_THROW_ON_ERROR);
                foreach (array_slice($files, $state['verified'], 250, true) as $relative => $hash) {
                    if (str_starts_with($relative, '/') || str_contains($relative, '..') || str_contains($relative, '\\')) {
                        throw new RuntimeException('Invalid release file path.');
                    }
                    $file = $this->public.'/'.$relative;
                    $this->noLinks($file);
                    if (! is_file($file) || hash_file('sha256', $file) !== $hash) {
                        throw new RuntimeException('Deployed files do not match the complete release: '.$relative);
                    }
                    $state['verified']++;
                }
                $state['phase'] = $state['verified'] === count($files) ? 'verified' : 'verifying';
                if ($action === 'finish') {
                    if ($state['phase'] !== 'verified') {
                        throw new RuntimeException('Verify the complete release before reopening.');
                    }
                    foreach (['config.php', 'routes-v7.php'] as $name) {
                        $cache = $this->app.'/bootstrap/cache/'.$name;
                        $this->noLinks($cache);
                        if (is_file($cache) && ! unlink($cache)) {
                            throw new RuntimeException('Could not clear obsolete compiled cache.');
                        }
                    }
                    $state['phase'] = 'finishing';
                    $this->write($path, json_encode($state, JSON_THROW_ON_ERROR));
                    if (! unlink($this->app.'/storage/framework/maintenance.php')) {
                        throw new RuntimeException('Could not remove release maintenance.');
                    }
                    $state['phase'] = 'finished';
                }
                $this->write($path, json_encode($state, JSON_THROW_ON_ERROR));
            }

            return ['phase' => $state['phase'], 'ready_after' => $state['ready_after'], 'verified' => $state['verified']];
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    private function marker(): string
    {
        return "<?php\n// Release ".$this->release['id']."\nhttp_response_code(503);\nheader('Retry-After: 60');\nheader('Cache-Control: no-store');\necho 'Website update in progress';\nexit;\n";
    }

    private function uploads(): array
    {
        $hashes = [];
        foreach ([$this->public.'/media/uploads', $this->app.'/storage/app/private', $this->app.'/storage/app/public'] as $root) {
            $this->noLinks($root);
            if (! is_dir($root)) {
                continue;
            }
            $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
            foreach ($iterator as $file) {
                if (str_starts_with($file->getPathname(), $this->directory.'/')
                    || str_contains($file->getPathname(), '/catalogue-backups/')) {
                    continue;
                }
                if ($file->isLink()) {
                    throw new RuntimeException('Owner storage must not contain symlinks.');
                }
                if ($file->isFile()) {
                    $hash = hash_file('sha256', $file->getPathname());
                    if ($hash === false) {
                        throw new RuntimeException('Could not verify an owner upload.');
                    }
                    $hashes[$file->getPathname()] = $hash;
                }
            }
        }
        ksort($hashes);

        return $hashes;
    }

    private function noLinks(string $path): void
    {
        for ($current = $path; $current !== dirname($current); $current = dirname($current)) {
            if (is_link($current)) {
                throw new RuntimeException('Release paths must not contain symlinks.');
            }
        }
    }

    private function read(string $path): string
    {
        $this->noLinks($path);
        $content = file_get_contents($path);
        if ($content === false) {
            throw new RuntimeException('Could not read release state.');
        }

        return $content;
    }

    private function write(string $path, string $content): void
    {
        $this->noLinks($path);
        if (file_put_contents($path, $content, LOCK_EX) !== strlen($content)) {
            throw new RuntimeException('Could not save release state.');
        }
    }
}
