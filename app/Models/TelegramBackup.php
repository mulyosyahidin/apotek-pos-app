<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TelegramBackup extends Model
{
    public const STATUS_SENT = 'sent';

    public const STATUS_FAILED = 'failed';

    /**
     * The upload went out but Telegram did not answer in time: the file is
     * often in the channel anyway, without a message id to download it here.
     */
    public const STATUS_UNCONFIRMED = 'unconfirmed';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'filename',
        'file_size',
        'status',
        'telegram_message_id',
        'telegram_file_id',
        'error_message',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'file_size' => 'integer',
            'telegram_message_id' => 'integer',
        ];
    }

    /**
     * The Bot API only lets a bot download files of up to 20 MB.
     */
    public function isDownloadable(): bool
    {
        return $this->status === self::STATUS_SENT
            && filled($this->telegram_file_id)
            && ($this->file_size === null || $this->file_size <= 20 * 1024 * 1024);
    }
}
