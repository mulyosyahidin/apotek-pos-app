import { Link } from '@inertiajs/react';
import { Heading } from '@/Components/Catalyst/heading';

const tabs = [
    { label: 'Riwayat', routeName: 'telegram-backups.index' },
    { label: 'Pengaturan', routeName: 'telegram-backups.settings' },
];

/**
 * Shared heading and tabs for the "Backup Telegram" pages.
 */
export default function TelegramBackupHeader({ success, error }) {
    return (
        <>
            <Heading>Backup Telegram</Heading>
            <p className="mt-2 text-sm text-zinc-500 dark:text-zinc-400">
                Database dibackup otomatis setiap hari pukul 00:00 dan dikirim
                ke Telegram.
            </p>

            <nav className="mt-6 flex gap-6 border-b border-zinc-950/10 dark:border-white/10">
                {tabs.map((tab) => {
                    const isCurrent = route().current(tab.routeName);

                    return (
                        <Link
                            key={tab.routeName}
                            href={route(tab.routeName)}
                            aria-current={isCurrent ? 'page' : undefined}
                            className={`-mb-px border-b-2 pb-3 text-sm font-medium ${
                                isCurrent
                                    ? 'border-zinc-950 text-zinc-950 dark:border-white dark:text-white'
                                    : 'border-transparent text-zinc-500 hover:border-zinc-300 hover:text-zinc-700 dark:text-zinc-400 dark:hover:text-zinc-200'
                            }`}
                        >
                            {tab.label}
                        </Link>
                    );
                })}
            </nav>

            {success && (
                <div className="mt-4 text-sm font-medium text-green-600 dark:text-green-400">
                    {success}
                </div>
            )}

            {error && (
                <div className="mt-4 text-sm font-medium text-red-600 dark:text-red-400">
                    {error}
                </div>
            )}
        </>
    );
}
