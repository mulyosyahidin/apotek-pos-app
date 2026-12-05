import PageTabs from '@/Components/PageTabs';

const TABS = [
    { name: 'Identitas Toko', routeName: 'settings.store.edit' },
    { name: 'Print Nota', routeName: 'settings.receipt.edit' },
    { name: 'Stok Opname', routeName: 'settings.stock-opname.edit' },
    { name: 'Kedaluwarsa', routeName: 'settings.expiry.edit' },
    { name: 'Pemesanan', routeName: 'settings.purchase-order.edit' },
    { name: 'Backup Telegram', routeName: 'settings.telegram.edit' },
];

export default function SettingsTabs() {
    return <PageTabs tabs={TABS} label="Pengaturan" />;
}
