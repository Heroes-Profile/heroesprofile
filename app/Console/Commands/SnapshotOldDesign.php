<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use PharData;
use Symfony\Component\Process\Process;

/**
 * Copies a ref's frontend into resources/old, which old.* hosts are served from
 * (see AppServiceProvider). Replaces whatever is there.
 */
class SnapshotOldDesign extends Command
{
    protected $signature = 'old-design:snapshot {ref=develop : Branch or commit to copy the frontend from}';

    protected $description = 'Copy a ref\'s resources/{js,views,css} and tailwind.config.js into the old design tree';

    public function handle(): int
    {
        $ref = $this->argument('ref');

        $sha = $this->git(['rev-parse', '--verify', $ref.'^{commit}']);
        if ($sha === null) {
            $this->error("Unknown ref: {$ref}");

            return self::FAILURE;
        }

        $work = storage_path('framework/old-design-snapshot');
        File::deleteDirectory($work);
        File::ensureDirectoryExists($work);
        $tar = $work.'/snapshot.tar';

        if ($this->git(['archive', '--format=tar', '-o', $tar, $sha, 'resources/js', 'resources/views', 'resources/css', 'tailwind.config.js']) === null) {
            $this->error('git archive failed');

            return self::FAILURE;
        }

        try {
            $this->copy($work, $tar);
        } finally {
            File::deleteDirectory($work);
        }

        $this->info('resources/old is now '.substr($sha, 0, 8)." ({$ref}). Check `git status` before committing.");

        return self::SUCCESS;
    }

    private function copy(string $work, string $tar): void
    {
        (new PharData($tar))->extractTo($work.'/tree');

        $old = resource_path('old');
        File::deleteDirectory($old);
        File::ensureDirectoryExists($old);
        foreach (['js', 'views', 'css'] as $dir) {
            if (! File::moveDirectory($work.'/tree/resources/'.$dir, $old.'/'.$dir)) {
                throw new \RuntimeException("Couldn't move resources/{$dir} into resources/old");
            }
        }

        foreach (File::allFiles($old.'/views') as $file) {
            $blade = $file->getContents();
            $patched = str_replace(
                ["'resources/css/app.css'", "'resources/js/app.js'"],
                ["'resources/old/css/app.css'", "'resources/old/js/app.js'"],
                $blade
            );
            if ($patched !== $blade) {
                File::put($file->getPathname(), $patched);
            }
        }

        File::put($old.'/css/app.css', $this->withConfig(File::get($old.'/css/app.css')));

        $config = File::get($work.'/tree/tailwind.config.js');
        File::put(base_path('tailwind.old.config.js'), preg_replace('#\./resources/(?!old/)#', './resources/old/', $config));
    }

    // @config has to follow the leading @imports
    private function withConfig(string $css): string
    {
        $lines = preg_split('/\R/', $css);
        $at = 0;
        foreach ($lines as $i => $line) {
            $trimmed = trim($line);
            if ($trimmed === '' || str_starts_with($trimmed, '/*')) {
                continue;
            }
            if (! str_starts_with($trimmed, '@import')) {
                break;
            }
            $at = $i + 1;
        }

        array_splice($lines, $at, 0, ['@config "../../../tailwind.old.config.js";']);

        return implode("\n", $lines);
    }

    private function git(array $args): ?string
    {
        $process = new Process(['git', ...$args], base_path());
        $process->run();

        return $process->isSuccessful() ? trim($process->getOutput()) : null;
    }
}
