<?php

namespace App\Services\Cad;

/**
 * A BySoft .bvc and a CypCut .lxds are ZIP archives: a program renamed to
 * .zip (sent by e-mail, exported) is recognised by its content.
 */
class CadArchiveFormat
{
    /**
     * 'bvc' (JobInfo.xml), 'lxds' (Nest2D) or null for any other archive.
     */
    public static function detect(string $path): ?string
    {
        $zip = new \ZipArchive();
        if ($zip->open($path, \ZipArchive::RDONLY) !== true) {
            return null;
        }

        try {
            return match (true) {
                $zip->locateName('JobInfo.xml') !== false               => 'bvc',
                $zip->locateName('Nest2D/Parts/content.xml') !== false => 'lxds',
                default                                                 => null,
            };
        } finally {
            $zip->close();
        }
    }
}
