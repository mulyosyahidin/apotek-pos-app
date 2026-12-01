import * as Headless from '@headlessui/react';
import { Head } from '@inertiajs/react';
import { CheckCircleIcon } from '@heroicons/react/20/solid';
import { Divider } from '@/Components/Catalyst/divider';
import InputError from '@/Components/InputError';
import {
    GroupHeader,
    ImageField,
    SettingRow,
} from '@/Components/Settings/Fields';
import SaveBar from '@/Components/Settings/SaveBar';
import SettingsShell from '@/Components/Settings/SettingsShell';
import useImageForm from '@/Components/Settings/useImageForm';

function PrintDialogSwitch({ checked, onChange }) {
    return (
        <Headless.Field className="flex items-center justify-between gap-4 rounded-lg p-4 ring-1 ring-zinc-950/10 dark:ring-white/10">
            <Headless.Label className="text-sm/6 font-medium text-zinc-950 dark:text-white">
                {checked ? 'Aktif' : 'Nonaktif'}
            </Headless.Label>
            <Headless.Switch
                checked={checked}
                onChange={onChange}
                className="group relative inline-flex h-6 w-11 shrink-0 cursor-pointer rounded-full bg-zinc-200 p-0.5 transition-colors duration-200 ease-in-out data-[checked]:bg-zinc-900 data-[focus]:outline data-[focus]:outline-2 data-[focus]:outline-offset-2 data-[focus]:outline-blue-500 dark:bg-white/10 dark:data-[checked]:bg-white"
            >
                <span
                    aria-hidden="true"
                    className="pointer-events-none inline-block size-5 translate-x-0 rounded-full bg-white shadow ring-1 ring-zinc-950/5 transition duration-200 ease-in-out group-data-[checked]:translate-x-5 dark:group-data-[checked]:bg-zinc-900"
                />
            </Headless.Switch>
        </Headless.Field>
    );
}

function PaperSizeOptions({ options, value, onChange }) {
    return (
        <Headless.RadioGroup
            value={value}
            onChange={onChange}
            aria-label="Jenis printer nota"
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
    );
}

export default function ReceiptSettings({ settings, paperSizes, success }) {
    const { data, setData, processing, errors, imageProps, submit } =
        useImageForm({
            fields: {
                show_print_dialog: settings.show_print_dialog,
                paper_size: settings.paper_size,
            },
            imageKeys: ['receipt_logo'],
            settings,
            routeName: 'settings.receipt.update',
        });

    return (
        <>
            <Head title="Pengaturan Print Nota" />

            <SettingsShell success={success}>
                <form onSubmit={submit}>
                    <GroupHeader
                        title="Print Nota"
                        description="Berlaku untuk semua kasir."
                    />

                    <SettingRow
                        title="Logo Nota"
                        description="Opsional. Dicetak di bagian atas nota. Pakai versi hitam-putih berlatar putih agar jelas di printer thermal. PNG atau JPG, maksimal 1 MB."
                    >
                        <ImageField
                            label="Logo nota"
                            accept="image/png,image/jpeg"
                            // Always white: the preview stands for paper.
                            previewClassName="h-20 w-40 bg-white p-2"
                            {...imageProps('receipt_logo')}
                        />
                    </SettingRow>

                    <Divider className="my-10" soft />

                    <SettingRow
                        title="Dialog Cetak Nota"
                        description="Jika aktif, setelah transaksi tersimpan kasir langsung ditawari mencetak nota. Jika nonaktif, kasir langsung lanjut ke transaksi berikutnya."
                    >
                        <PrintDialogSwitch
                            checked={data.show_print_dialog}
                            onChange={(value) =>
                                setData('show_print_dialog', value)
                            }
                        />
                        <InputError
                            message={errors.show_print_dialog}
                            className="mt-2"
                        />
                    </SettingRow>

                    <Divider className="my-10" soft />

                    <SettingRow
                        title="Printer Nota"
                        required
                        description="Menentukan lebar dan tata letak nota."
                    >
                        <PaperSizeOptions
                            options={paperSizes}
                            value={data.paper_size}
                            onChange={(value) => setData('paper_size', value)}
                        />
                        <InputError
                            message={errors.paper_size}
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
