import * as Headless from '@headlessui/react';
import { Head, useForm } from '@inertiajs/react';
import { CheckCircleIcon } from '@heroicons/react/20/solid';
import { Divider } from '@/Components/Catalyst/divider';
import InputError from '@/Components/InputError';
import { GroupHeader, SettingRow } from '@/Components/Settings/Fields';
import SaveBar from '@/Components/Settings/SaveBar';
import SettingsShell from '@/Components/Settings/SettingsShell';

export default function StockOpnameSettings({ salesBlock, options, success }) {
    const { data, setData, put, processing, errors } = useForm({
        sales_block: salesBlock,
    });

    const submit = (e) => {
        e.preventDefault();
        put(route('settings.stock-opname.update'), { preserveScroll: true });
    };

    return (
        <>
            <Head title="Pengaturan Stok Opname" />

            <SettingsShell success={success}>
                <form onSubmit={submit}>
                    <GroupHeader
                        title="Stok Opname"
                        description="Berlaku untuk semua kasir selama ada draft stok opname."
                    />

                    <SettingRow
                        title="Penjualan Selama Stok Opname"
                        required
                        description="Menentukan penjualan mana yang ditahan sampai stok opname diselesaikan atau dibatalkan. Kasir melihat pemberitahuan di halaman Kasir."
                    >
                        <Headless.RadioGroup
                            value={data.sales_block}
                            onChange={(value) => setData('sales_block', value)}
                            aria-label="Penjualan selama stok opname"
                            className="space-y-3"
                        >
                            {options.map((option) => (
                                <Headless.Radio
                                    key={option.value}
                                    value={option.value}
                                    className="group relative flex cursor-pointer items-start gap-3 rounded-lg p-4 ring-1 ring-zinc-950/10 data-[focus]:outline data-[focus]:outline-2 data-[focus]:outline-offset-2 data-[focus]:outline-blue-500 data-[checked]:ring-2 data-[checked]:ring-zinc-900 dark:ring-white/10 dark:data-[checked]:ring-white"
                                >
                                    <div className="min-w-0 flex-1">
                                        <p className="text-sm/6 font-medium text-zinc-950 dark:text-white">
                                            {option.label}
                                        </p>
                                        <p className="text-sm/6 text-zinc-500 dark:text-zinc-400">
                                            {option.description}
                                        </p>
                                    </div>
                                    <CheckCircleIcon
                                        aria-hidden="true"
                                        className="invisible size-5 shrink-0 text-zinc-900 group-data-[checked]:visible dark:text-white"
                                    />
                                </Headless.Radio>
                            ))}
                        </Headless.RadioGroup>
                        <InputError
                            message={errors.sales_block}
                            className="mt-2"
                        />
                    </SettingRow>

                    <Divider className="my-10" soft />

                    <SaveBar processing={processing} />
                </form>
            </SettingsShell>
        </>
    );
}
