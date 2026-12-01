import PageTabs from '@/Components/PageTabs';

const TABS = [
    { name: 'Identitas Toko', routeName: 'settings.store.edit' },
    { name: 'Print Nota', routeName: 'settings.receipt.edit' },
    { name: 'Backup Telegram', routeName: 'settings.telegram.edit' },
];

export default function SettingsTabs() {
    return <PageTabs tabs={TABS} label="Pengaturan" />;
}
