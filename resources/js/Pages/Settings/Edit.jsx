import * as Headless from '@headlessui/react';
import { Head, useForm } from '@inertiajs/react';
import clsx from 'clsx';
import { useEffect, useMemo, useRef } from 'react';
import { PhotoIcon } from '@heroicons/react/24/outline';
import { CheckCircleIcon } from '@heroicons/react/20/solid';
import AdminLayout from '@/Layouts/AdminLayout';
import { Button } from '@/Components/Catalyst/button';
import { Divider } from '@/Components/Catalyst/divider';
import { Heading, Subheading } from '@/Components/Catalyst/heading';
import { Input } from '@/Components/Catalyst/input';
import { Text } from '@/Components/Catalyst/text';
import { Textarea } from '@/Components/Catalyst/textarea';
import InputError from '@/Components/InputError';

// The uploadable images; each has `<key>` (the file) and `remove_<key>` in the form.
const IMAGE_KEYS = ['web_logo', 'favicon', 'receipt_logo'];

function SettingRow({ title, required = false, description, children }) {
    return (
        <section className="grid gap-x-8 gap-y-6 sm:grid-cols-2">
            <div className="space-y-1">
                <Subheading>
                    {title}
                    {required && (
                        <span className="font-bold text-red-500"> *</span>
                    )}
                </Subheading>
                <Text>{description}</Text>
            </div>
            <div>{children}</div>
        </section>
    );
}

function GroupHeader({ title, description }) {
    return (
        <div className="mb-8">
            <h2 className="text-lg/7 font-semibold text-zinc-950 dark:text-white sm:text-base/7">
                {title}
            </h2>
            <Text className="mt-1">{description}</Text>
        </div>
    );
}

function ImageField({
    label,
    accept,
    previewClassName,
    imageClassName = 'size-full object-contain',
    currentUrl,
    file,
    removed,
    onSelect,
    onRemove,
    error,
}) {
    const inputRef = useRef(null);
    // Preview the picked file without uploading it; free the blob URL after.
    const previewUrl = useMemo(
        () => (file ? URL.createObjectURL(file) : null),
        [file],
    );

    useEffect(
        () => () => {
            if (previewUrl) {
                URL.revokeObjectURL(previewUrl);
            }
        },
        [previewUrl],
    );

    const shownUrl = previewUrl ?? (removed ? null : currentUrl);

    return (
        <div>
            <div className="flex flex-wrap items-center gap-4">
                <div
                    className={clsx(
                        'flex shrink-0 items-center justify-center overflow-hidden rounded-lg ring-1 ring-zinc-950/10 dark:ring-white/10',
                        previewClassName,
                    )}
                >
                    {shownUrl ? (
                        <img
                            src={shownUrl}
                            alt={label}
                            className={imageClassName}
                        />
                    ) : (
                        <PhotoIcon
                            aria-hidden="true"
                            className="size-8 text-zinc-400"
                        />
                    )}
                </div>

                <div className="flex flex-wrap gap-2">
                    <Button
                        type="button"
                        outline
                        className="cursor-pointer"
                        onClick={() => inputRef.current?.click()}
                    >
                        {shownUrl ? 'Ganti' : 'Pilih Gambar'}
                    </Button>
                    {shownUrl && (
                        <Button
                            type="button"
                            plain
                            className="cursor-pointer"
                            onClick={() => {
                                if (inputRef.current) {
                                    inputRef.current.value = '';
                                }

                                onRemove();
                            }}
                        >
                            Hapus
                        </Button>
                    )}
                </div>

                <input
                    ref={inputRef}
                    type="file"
                    accept={accept}
                    className="hidden"
                    aria-label={label}
                    onChange={(e) => onSelect(e.target.files?.[0] ?? null)}
                />
            </div>

            {removed && !file && currentUrl && (
                <p className="mt-2 text-sm text-amber-600 dark:text-amber-400">
                    Gambar akan dihapus saat pengaturan disimpan.
                </p>
            )}
            <InputError message={error} className="mt-2" />
        </div>
    );
}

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

export default function SettingsEdit({ settings, paperSizes, success }) {
    const { data, setData, post, processing, errors, transform } = useForm({
        name: settings.name ?? '',
        address: settings.address ?? '',
        web_logo: null,
        remove_web_logo: false,
        favicon: null,
        remove_favicon: false,
        receipt_logo: null,
        remove_receipt_logo: false,
        show_print_dialog: settings.show_print_dialog,
        paper_size: settings.paper_size,
    });

    // Send an image only when one was picked, so an empty field is not
    // mistaken for an upload.
    transform((values) => {
        const sent = { ...values };

        IMAGE_KEYS.forEach((key) => {
            if (!sent[key]) {
                delete sent[key];
            }
        });

        return sent;
    });

    const imageProps = (key) => ({
        currentUrl: settings[`${key}_url`],
        file: data[key],
        removed: data[`remove_${key}`],
        error: errors[key],
        onSelect: (file) =>
            setData((prev) => ({
                ...prev,
                [key]: file,
                [`remove_${key}`]: false,
            })),
        onRemove: () =>
            setData((prev) => ({
                ...prev,
                [key]: null,
                [`remove_${key}`]: true,
            })),
    });

    const submit = (e) => {
        e.preventDefault();

        post(route('settings.update'), {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () =>
                setData((prev) => {
                    const next = { ...prev };

                    IMAGE_KEYS.forEach((key) => {
                        next[key] = null;
                        next[`remove_${key}`] = false;
                    });

                    return next;
                }),
        });
    };

    return (
        <>
            <Head title="Pengaturan" />

            <AdminLayout>
                <Heading>Pengaturan</Heading>
                <Text className="mt-1">
                    Identitas toko dan cara nota dicetak setelah transaksi.
                </Text>

                {success && (
                    <div className="mt-2 text-sm font-medium text-green-600 dark:text-green-400">
                        {success}
                    </div>
                )}

                <Divider className="my-10 mt-6" />

                <form onSubmit={submit}>
                    <GroupHeader
                        title="Identitas Toko"
                        description="Nama, alamat, dan tampilan apotek di aplikasi."
                    />

                    <SettingRow
                        title="Nama Toko"
                        required
                        description="Nama apotek seperti yang ingin dibaca pelanggan di nota."
                    >
                        <Input
                            aria-label="Nama toko"
                            name="name"
                            maxLength={100}
                            value={data.name}
                            invalid={Boolean(errors.name)}
                            onChange={(e) => setData('name', e.target.value)}
                        />
                        <InputError message={errors.name} className="mt-2" />
                    </SettingRow>

                    <Divider className="my-10" soft />

                    <SettingRow
                        title="Alamat"
                        required
                        description="Alamat lengkap, boleh ditambah nomor telepon."
                    >
                        <Textarea
                            aria-label="Alamat toko"
                            name="address"
                            rows={3}
                            maxLength={255}
                            value={data.address}
                            invalid={Boolean(errors.address)}
                            onChange={(e) => setData('address', e.target.value)}
                        />
                        <InputError message={errors.address} className="mt-2" />
                    </SettingRow>

                    <Divider className="my-10" soft />

                    <SettingRow
                        title="Logo Aplikasi"
                        description="Opsional. Tampil di samping nama toko di sidebar. Pakai gambar persegi (misalnya 512 × 512 px). PNG, JPG, atau WEBP, maksimal 1 MB."
                    >
                        <ImageField
                            label="Logo aplikasi"
                            accept="image/png,image/jpeg,image/webp"
                            previewClassName="size-20 bg-zinc-50 dark:bg-white/5"
                            {...imageProps('web_logo')}
                        />
                    </SettingRow>

                    <Divider className="my-10" soft />

                    <SettingRow
                        title="Favicon"
                        description="Opsional. Ikon kecil di tab browser. Pakai gambar persegi (32 × 32 px atau lebih). PNG atau ICO, maksimal 512 KB."
                    >
                        <ImageField
                            label="Favicon"
                            accept="image/png,image/x-icon,image/vnd.microsoft.icon,.ico"
                            previewClassName="size-20 bg-zinc-50 dark:bg-white/5"
                            imageClassName="size-8 object-contain"
                            {...imageProps('favicon')}
                        />
                    </SettingRow>

                    <Divider className="my-12" />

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

                    <div className="flex justify-end">
                        <Button
                            type="submit"
                            disabled={processing}
                            className={clsx(
                                processing
                                    ? 'cursor-not-allowed'
                                    : 'cursor-pointer',
                            )}
                        >
                            {processing ? 'Menyimpan...' : 'Simpan'}
                        </Button>
                    </div>
                </form>
            </AdminLayout>
        </>
    );
}
