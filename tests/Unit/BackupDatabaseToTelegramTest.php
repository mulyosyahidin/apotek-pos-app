<?php

use DefStudio\Telegraph\DTO\Attachment;
use DefStudio\Telegraph\Facades\Telegraph;
use DefStudio\Telegraph\Telegraph as TelegraphClient;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;

uses(Tests\TestCase::class);

it('compresses the database dump as tar gz before sending it to Telegram', function () {
    $now = Carbon::parse('2026-10-26 00:00:00');
    $this->travelTo($now);

    $backupDirectory = storage_path('app/backups/database');
    $fakeDumpPath = storage_path('framework/testing/fake-mysqldump');
    $filenamePrefix = 'apotek_test_20261026_000000';
    $sqlFilename = $filenamePrefix.'.sql';
    $sqlPath = $backupDirectory.DIRECTORY_SEPARATOR.$sqlFilename;
    $archiveFilename = $filenamePrefix.'.tar.gz';
    $archivePath = $backupDirectory.DIRECTORY_SEPARATOR.$archiveFilename;
    $dumpContents = "-- test database dump\nCREATE TABLE medicines (id BIGINT);\n";

    File::ensureDirectoryExists(dirname($fakeDumpPath));
    File::put($fakeDumpPath, <<<'PHP'
#!/usr/bin/env php
<?php

foreach ($argv as $argument) {
    if (str_starts_with($argument, '--result-file=')) {
        file_put_contents(substr($argument, strlen('--result-file=')), "-- test database dump\nCREATE TABLE medicines (id BIGINT);\n");

        exit(0);
    }
}

fwrite(STDERR, "Missing --result-file argument.\n");
exit(1);
PHP);
    chmod($fakeDumpPath, 0755);

    File::delete([$sqlPath, $archivePath]);

    config([
        'database.default' => 'mysql',
        'database.connections.mysql.database' => 'apotek_test',
        'database.connections.mysql.host' => '127.0.0.1',
        'database.connections.mysql.port' => 3306,
        'database.connections.mysql.username' => 'root',
        'database.connections.mysql.password' => '',
        'database.connections.mysql.unix_socket' => '',
        'services.database_backup.mysqldump_path' => $fakeDumpPath,
        'services.telegram.bot_token' => 'test-token',
        'services.telegram.chat_id' => 'test-chat',
    ]);

    $telegraph = Telegraph::fake();

    try {
        $this->artisan('backup:database-to-telegram')
            ->expectsOutput("Backup database berhasil dikirim ke Telegram: {$archiveFilename}")
            ->assertSuccessful();

        expect($archivePath)->toBeFile()
            ->and($sqlPath)->not->toBeFile();

        $archive = new PharData($archivePath);

        expect(isset($archive[$sqlFilename]))->toBeTrue()
            ->and($archive[$sqlFilename]->getContent())->toBe($dumpContents);

        $telegraph->assertSentFiles(TelegraphClient::ENDPOINT_SEND_DOCUMENT, [
            'document' => new Attachment($archivePath, $archiveFilename),
        ]);
    } finally {
        File::delete([$fakeDumpPath, $sqlPath, $archivePath]);
        $this->travelBack();
    }
});
