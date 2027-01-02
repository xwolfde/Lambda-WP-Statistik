<?php

declare(strict_types=1);

namespace Xwolf\Lambda;

final class ArchiveDeletion {
    private string $directory = '';

    /** Validate every registered file before removing database records. */
    public function __construct(TrendImports $imports, int $tenant, private array $keys, private bool $removeDirectory = false) {
        if ($this->keys) {
            $this->directory = $imports->existingDirectory($tenant);
            $error = 'Archivdateien nicht sicher löschbar. Bitte das Mandantenarchiv prüfen. Es wurde nichts gelöscht.';
            if (PHP_OS_FAMILY !== 'Windows') {
                Accounts::check(is_writable($this->directory), $error);
            }
            foreach ($this->keys as $key) {
                Accounts::check(preg_match('/^[a-f0-9]{32}\.gz$/D', $key), $error);
                $file = $this->directory . '/' . $key;
                Accounts::check(!is_link($file) && is_file($file), $error);
                if (PHP_OS_FAMILY === 'Windows') {
                    // Check access without truncating the archive or relying on directory mode bits.
                    $handle = @fopen($file, 'r+b');
                    Accounts::check($handle, $error);
                    fclose($handle);
                }
            }
        }
    }

    /** Never unlink files before a successful commit. Leave unrelated files untouched. */
    public function clearArchive(): bool {
        if (!$this->keys) {
            return true;
        }
        if (is_link($this->directory) || realpath($this->directory) !== $this->directory) {
            return false;
        }
        $complete = true;
        foreach ($this->keys as $key) {
            $file = $this->directory . '/' . $key;
            if (is_link($file) || !@unlink($file)) {
                $complete = false;
            }
        }
        return $complete && (!$this->removeDirectory || @rmdir($this->directory));
    }
}
