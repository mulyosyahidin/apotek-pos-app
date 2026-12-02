import AdminLayout from '@/Layouts/AdminLayout';
import { Heading } from '@/Components/Catalyst/heading';
import { Text } from '@/Components/Catalyst/text';
import SettingsTabs from '@/Components/Settings/SettingsTabs';

export default function SettingsShell({ success, error, children }) {
    return (
        <AdminLayout>
            <Heading>Pengaturan</Heading>
            <Text className="mt-1">
                Identitas toko, cara nota dicetak, stok, kedaluwarsa, dan backup
                Telegram.
            </Text>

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
                <SettingsTabs />
            </div>

            <div className="mt-10">{children}</div>
        </AdminLayout>
    );
}
