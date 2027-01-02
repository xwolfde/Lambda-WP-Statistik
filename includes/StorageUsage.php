<?php

declare(strict_types=1);

namespace Xwolf\Lambda;

/** Aggregate sizes only. Do not list other owners' installations or filenames. */
final class StorageUsage {
    public function __construct(private Accounts $store, private Config $config) {
    }

    public function read(array $actor): array {
        Accounts::check($actor['system_admin']);
        $database = $this->store->query("SELECT SUM(data_length + index_length) FROM information_schema.tables
            WHERE table_schema=DATABASE() AND table_type='BASE TABLE'")->fetchColumn();
        $archive = new TrendImports($this->store, $actor['id'], $this->config);
        $bytes = 0;
        $missing = 0;
        $files = 0;
        $lastTenant = null;
        $directory = null;
        foreach ($this->store->query('SELECT tenant_id,archive_key FROM imports ORDER BY tenant_id') as $row) {
            if ($lastTenant !== $row['tenant_id']) {
                $lastTenant = $row['tenant_id'];
                try {
                    $directory = $archive->existingDirectory($lastTenant);
                } catch (\DomainException) {
                    $directory = null;
                }
            }
            $size = false;
            if ($directory && preg_match('/^[a-f0-9]{32}\.gz$/D', $row['archive_key'])) {
                $path = $directory . DIRECTORY_SEPARATOR . $row['archive_key'];
                if (!is_link($path) && is_file($path)) {
                    $size = @filesize($path);
                }
            }
            if ($size === false) {
                $missing++;
            } else {
                $bytes += $size;
                $files++;
            }
        }
        return ['database'=>(int) $database, 'archive'=>$bytes, 'files'=>$files, 'missing'=>$missing];
    }
}
