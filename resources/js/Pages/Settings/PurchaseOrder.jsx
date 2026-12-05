import { Head, useForm } from '@inertiajs/react';
import { Divider } from '@/Components/Catalyst/divider';
import { Input } from '@/Components/Catalyst/input';
import { Select } from '@/Components/Catalyst/select';
import InputError from '@/Components/InputError';
import { GroupHeader, SettingRow } from '@/Components/Settings/Fields';
import SaveBar from '@/Components/Settings/SaveBar';
import SettingsShell from '@/Components/Settings/SettingsShell';

const ROMAN_MONTHS = [
    'I',
    'II',
    'III',
    'IV',
    'V',
    'VI',
    'VII',
    'VIII',
    'IX',
    'X',
    'XI',
    'XII',
];

const TOKENS = [
    ['{NNN}', 'Nomor urut, jumlah N = jumlah digit (2 sampai 6), misal 001'],
    ['{YYYY}', 'Tahun, misal 2026'],
    ['{YY}', 'Tahun dua digit, misal 26'],
    ['{MM}', 'Bulan, misal 12'],
    ['{BULAN_ROMAWI}', 'Bulan dalam angka Romawi, misal XII'],
    ['{DD}', 'Tanggal, misal 05'],
    ['{YYYYMMDD}', 'Tanggal lengkap, misal 20261205'],
];

const pad = (value, length) => String(value).padStart(length, '0');

// The same rendering as the server's, for a preview only: the server checks
// the format when it is saved.
function renderNumber(format, date, sequence) {
    return format.replace(/\{([^{}]*)\}/g, (match, token) => {
        if (/^N{2,6}$/.test(token)) {
            return pad(sequence, token.length);
        }

        const year = date.getFullYear();
        const month = date.getMonth() + 1;
        const day = date.getDate();

        return (
            {
                YYYYMMDD: `${year}${pad(month, 2)}${pad(day, 2)}`,
                YYYY: String(year),
                YY: pad(year % 100, 2),
                MM: pad(month, 2),
                DD: pad(day, 2),
                BULAN_ROMAWI: ROMAN_MONTHS[month - 1],
            }[token] ?? match
        );
    });
}

export default function PurchaseOrderSettings({
    numberFormat,
    numberReset,
    resets,
    defaultFormat,
    maxFormatLength,
    success,
}) {
    const { data, setData, put, processing, errors } = useForm({
        number_format: numberFormat,
        number_reset: numberReset,
    });

    const submit = (e) => {
        e.preventDefault();
        put(route('settings.purchase-order.update'), { preserveScroll: true });
    };

    const today = new Date();

    return (
        <>
            <Head title="Pengaturan Pemesanan" />

            <SettingsShell success={success}>
                <form onSubmit={submit}>
                    <GroupHeader
                        title="Pemesanan"
                        description="Nomor surat pesanan (SP) diberikan saat pemesanan ditandai dipesan. Perubahan hanya berlaku untuk pemesanan berikutnya."
                    />

                    <SettingRow
                        title="Format Nomor SP"
                        required
                        description={`Gabungan teks dan kode di bawah, maksimal ${maxFormatLength} karakter. Bawaan: ${defaultFormat}.`}
                    >
                        <Input
                            aria-label="Format nomor surat pesanan"
                            required
                            maxLength={maxFormatLength}
                            value={data.number_format}
                            onChange={(e) =>
                                setData('number_format', e.target.value)
                            }
                        />
                        <InputError
                            message={errors.number_format}
                            className="mt-2"
                        />
                        {data.number_format && (
                            <p className="mt-2 text-sm text-zinc-600 dark:text-zinc-300">
                                Contoh hari ini:{' '}
                                <span className="font-semibold text-zinc-950 dark:text-white">
                                    {renderNumber(data.number_format, today, 1)}
                                </span>
                            </p>
                        )}
                        <dl className="mt-4 grid grid-cols-[auto_1fr] gap-x-4 gap-y-1 text-xs">
                            {TOKENS.map(([token, description]) => (
                                <div key={token} className="contents">
                                    <dt className="font-mono font-semibold text-zinc-950 dark:text-white">
                                        {token}
                                    </dt>
                                    <dd className="text-zinc-500 dark:text-zinc-400">
                                        {description}
                                    </dd>
                                </div>
                            ))}
                        </dl>
                    </SettingRow>

                    <Divider className="my-10" soft />

                    <SettingRow
                        title="Nomor Urut Diulang"
                        required
                        description="Kapan nomor urut kembali ke 1. Format harus memuat tanggal yang sesuai, misal bulan dan tahun bila diulang setiap bulan, agar nomor tidak pernah sama."
                    >
                        <Select
                            aria-label="Nomor urut diulang"
                            value={data.number_reset}
                            onChange={(e) =>
                                setData('number_reset', e.target.value)
                            }
                        >
                            {Object.entries(resets).map(([value, label]) => (
                                <option key={value} value={value}>
                                    {label}
                                </option>
                            ))}
                        </Select>
                        <InputError
                            message={errors.number_reset}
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
