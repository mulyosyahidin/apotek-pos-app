<?php

namespace App\Support;

use Symfony\Component\Process\Process;

/**
 * Runs mysqldump for a database connection. Used by the backup page job and the
 * daily Telegram backup command.
 *
 * The password is passed through a temporary option file (--defaults-extra-file,
 * readable only by the current user) instead of --password=..., so it never
 * shows up in the process list (bug #20).
 */
final class MysqlDump
{
    /**
     * @param  array<string, mixed>  $connection
     */
    public static function run(array $connection, string $resultFile, int $timeout): Process
    {
        $credentialsFile = null;
        $command = [config('services.database_backup.mysqldump_path', 'mysqldump')];

        if (filled($connection['password'] ?? null)) {
            $credentialsFile = self::writeCredentialsFile((string) $connection['password']);
            // Must be the first option, as required by mysqldump.
            $command[] = '--defaults-extra-file='.$credentialsFile;
        }

        array_push(
            $command,
            '--single-transaction',
            '--quick',
            '--routines',
            '--triggers',
            '--events',
            '--no-tablespaces',
            '--host='.$connection['host'],
            '--port='.(string) $connection['port'],
            '--user='.$connection['username'],
            '--result-file='.$resultFile,
        );

        if (filled($connection['unix_socket'] ?? null)) {
            $command[] = '--socket='.$connection['unix_socket'];
        }

        $command[] = $connection['database'];

        try {
            $process = new Process($command);
            $process->setTimeout($timeout);
            $process->run();

            return $process;
        } finally {
            if ($credentialsFile !== null && is_file($credentialsFile)) {
                unlink($credentialsFile);
            }
        }
    }

    private static function writeCredentialsFile(string $password): string
    {
        $path = tempnam(sys_get_temp_dir(), 'mysqldump-');
        chmod($path, 0600);

        // Option file values may be quoted; escape backslashes and quotes.
        file_put_contents($path, "[client]\npassword=\"".addcslashes($password, '\\"')."\"\n");

        return $path;
    }
}
