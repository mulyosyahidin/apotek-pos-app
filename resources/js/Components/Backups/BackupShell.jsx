import AdminLayout from '@/Layouts/AdminLayout';
import { Heading } from '@/Components/Catalyst/heading';
import PageTabs from '@/Components/PageTabs';

const TABS = [
    { name: 'Backup Lokal', routeName: 'backups.index' },
    { name: 'Backup Telegram', routeName: 'telegram-backups.index' },
];

/**
 * Heading, flash messages and tabs shared by the "Backup Data" pages.
 * `action` is an optional button shown beside the heading.
 */
export default function BackupShell({ action, success, error, children }) {
    return (
        <AdminLayout>
            <div className="flex items-center justify-between">
                <Heading>Backup Data</Heading>
                {action}
            </div>

            {success && (
                <div className="mt-2 text-sm font-medium text-green-600 dark:text-green-400">
                    {success}
                </div>
            )}

            {error && (
                <div className="mt-2 text-sm font-medium text-red-600 dark:text-red-400">
                    {error}
                </div>
            )}

            <div className="mt-6">
                <PageTabs tabs={TABS} label="Backup Data" />
            </div>

            <div className="mt-6">{children}</div>
        </AdminLayout>
    );
}
