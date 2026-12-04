import RequiredMark from '@/Components/RequiredMark';
import { Head, router, useForm } from '@inertiajs/react';
import { useRef, useState } from 'react';
import AdminLayout from '@/Layouts/AdminLayout';
import BackButton from '@/Components/BackButton';
import InputError from '@/Components/InputError';
import { Button } from '@/Components/Catalyst/button';
import {
    Dialog,
    DialogActions,
    DialogBody,
    DialogTitle,
} from '@/Components/Catalyst/dialog';
import { Heading, Subheading } from '@/Components/Catalyst/heading';
import { Input } from '@/Components/Catalyst/input';
import { Select } from '@/Components/Catalyst/select';
import { Textarea } from '@/Components/Catalyst/textarea';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/Components/Catalyst/table';
import {
    CheckIcon,
    PencilSquareIcon,
    TrashIcon,
    XMarkIcon,
} from '@heroicons/react/24/outline/index.js';
import { ArrowDownTrayIcon, PrinterIcon } from '@heroicons/react/16/solid';
import ProductSelect from '@/Pages/Pos/Components/ProductSelect';
import {
    formatDate,
    formatDateWithTime,
    formatRupiah,
    formatStockBreakdown,
    isExpired,
} from '@/utils.js';
import { badgeClass, statusClass } from './status.js';

const DISPOSAL = 'disposal';

// Common ways of destroying medicines, offered while typing.
const DISPOSAL_METHODS = [
    'Dibakar (insinerator)',
    'Dihancurkan lalu dibuang',
    'Ditanam',
    'Dilarutkan/diencerkan lalu dibuang',
    'Diserahkan ke pihak ketiga berizin',
];

function Field({
    label,
    htmlFor,
    required = false,
    error,
    className = '',
    children,
}) {
    return (
        <div className={`min-w-0 ${className}`}>
            <label
                htmlFor={htmlFor}
                className="mb-2 block text-sm font-medium text-zinc-900 dark:text-zinc-100"
            >
                {label}
                {required && <RequiredMark />}
            </label>
            {children}
            <InputError message={error} className="mt-2" />
        </div>
    );
}

// A line's quantity in the base unit spelled out in the product's packages.
function RowBreakdown({ row, quantity }) {
    const text =
        quantity === null || quantity === undefined || !row.product
            ? null
            : formatStockBreakdown(
                  quantity,
                  row.product.unit,
                  row.product.packages,
              );

    return text ? (
        <span className="mt-1 block text-xs text-zinc-500 dark:text-zinc-400">
            = {text}
        </span>
    ) : null;
}

function Section({ title, children }) {
    return (
        <section className="rounded-xl border border-zinc-950/10 p-4 dark:border-white/10 sm:p-5">
            <Subheading className="mb-4">{title}</Subheading>
            {children}
        </section>
    );
}

function Details({ rows }) {
    return (
        <dl className="grid gap-x-5 gap-y-3 text-sm sm:grid-cols-2">
            {rows.map(([label, value, wide]) => (
                <div key={label} className={wide ? 'sm:col-span-2' : undefined}>
                    <dt className="text-zinc-500 dark:text-zinc-400">
                        {label}
                    </dt>
                    <dd className="whitespace-pre-line font-medium text-zinc-950 dark:text-white">
                        {value || '-'}
                    </dd>
                </div>
            ))}
        </dl>
    );
}

// The destruction details of the form: the saved ones, else empty with the
// responsible pharmacist (APJ) picked.
const initialDisposal = (disposal, defaultPharmacistId) => ({
    method: disposal?.method ?? '',
    place: disposal?.place ?? '',
    pharmacist_id: disposal
        ? (disposal.pharmacist_id ?? '')
        : (defaultPharmacistId ?? ''),
    witnesses: disposal?.witnesses?.length
        ? disposal.witnesses.map((witness) => ({
              name: witness.name ?? '',
              position: witness.position ?? '',
          }))
        : [{ name: '', position: '' }],
});

// "Name — SIPA 123", marked when it is the responsible pharmacist or the
// license has expired or is about to.
const pharmacistLabel = (pharmacist) =>
    [
        `${pharmacist.name} — SIPA ${pharmacist.license_number}`,
        pharmacist.is_responsible && '(APJ)',
        pharmacist.license_status === 'expired' && '(SIPA kedaluwarsa)',
        pharmacist.license_status === 'expiring' && '(SIPA segera habis)',
        !pharmacist.is_active && '(nonaktif)',
    ]
        .filter(Boolean)
        .join(' ');

export default function StockOutShow({
    event,
    summary,
    isAdmin,
    statuses,
    reasons,
    pharmacists,
    defaultPharmacistId,
    maxWitnesses,
    success,
}) {
    const isDraft = event.status === 'draft';
    const isWaiting = event.status === 'waiting_approval';
    const isOpen = isDraft || isWaiting;
    // A stock out waiting for approval is the admin's to change.
    const canEdit = isDraft || (isWaiting && isAdmin);
    const [confirm, setConfirm] = useState(null); // 'submit' | 'complete' | 'cancel' | 'return'
    const [actionError, setActionError] = useState(null);
    const [processing, setProcessing] = useState(false);
    const [returnNote, setReturnNote] = useState('');

    const [product, setProduct] = useState(null);
    const [batches, setBatches] = useState(null); // null: no product chosen
    const [loadingBatches, setLoadingBatches] = useState(false);
    const productSelectRef = useRef(null);

    const [editing, setEditing] = useState(null); // { id, quantity, note }
    const [editErrors, setEditErrors] = useState({});

    const header = useForm({
        reason: event.reason ?? '',
        event_date: event.event_date,
        note: event.note ?? '',
        disposal: initialDisposal(event.disposal, defaultPharmacistId),
    });
    const isDisposal = header.data.reason === DISPOSAL;
    const savedIsDisposal = event.reason === DISPOSAL;
    // A saved destruction with lines has a destruction report (a draft
    // until completed), printable once its place, pharmacist and witnesses
    // are saved.
    const reportMissing = event.report_missing ?? [];
    const canHaveReport =
        savedIsDisposal &&
        event.status !== 'cancelled' &&
        event.items.length > 0;
    const hasReport = canHaveReport && reportMissing.length === 0;

    const item = useForm({ product_batch_id: '', quantity: '', note: '' });

    // Only the destruction details of a destruction are sent.
    header.transform((data) => ({
        ...data,
        reason: data.reason || null,
        disposal: data.reason === DISPOSAL ? data.disposal : null,
    }));

    const setDisposal = (field, value) =>
        header.setData((data) => ({
            ...data,
            disposal: { ...data.disposal, [field]: value },
        }));

    const setWitness = (index, field, value) =>
        header.setData((data) => ({
            ...data,
            disposal: {
                ...data.disposal,
                witnesses: data.disposal.witnesses.map((witness, i) =>
                    i === index ? { ...witness, [field]: value } : witness,
                ),
            },
        }));

    const addWitness = () =>
        setDisposal('witnesses', [
            ...header.data.disposal.witnesses,
            { name: '', position: '' },
        ]);

    const removeWitness = (index) =>
        setDisposal(
            'witnesses',
            header.data.disposal.witnesses.filter((_, i) => i !== index),
        );

    const saveHeader = (e) => {
        e.preventDefault();
        header.patch(route('stock-outs.update', event.id), {
            preserveScroll: true,
            onSuccess: () => header.setDefaults(),
        });
    };

    const chooseProduct = async (chosen) => {
        setProduct(chosen || null);
        item.setData({ product_batch_id: '', quantity: '', note: '' });
        item.clearErrors();

        if (!chosen) {
            setBatches(null);

            return;
        }

        setLoadingBatches(true);

        try {
            const response = await fetch(
                route('stock-outs.batches', [event.id, chosen.id]),
                { headers: { Accept: 'application/json' } },
            );
            const data = await response.json();
            setBatches(data);

            // A single batch that can be added is chosen right away.
            const free = data.filter((batch) => !batch.in_event);

            if (free.length === 1) {
                item.setData('product_batch_id', String(free[0].id));
            }
        } catch {
            setBatches([]);
        }

        setLoadingBatches(false);
    };

    const chosenBatch = batches?.find(
        (batch) => String(batch.id) === String(item.data.product_batch_id),
    );

    const addItem = (e) => {
        e.preventDefault();
        item.post(route('stock-outs.items.store', event.id), {
            preserveScroll: true,
            onSuccess: () => {
                item.reset();
                setProduct(null);
                setBatches(null);
                productSelectRef.current?.reset();
            },
        });
    };

    const startEdit = (row) => {
        setEditErrors({});
        setEditing({
            id: row.id,
            quantity: row.quantity,
            note: row.note ?? '',
        });
    };

    const saveEdit = () =>
        router.patch(
            route('stock-outs.items.update', [event.id, editing.id]),
            { quantity: editing.quantity, note: editing.note },
            {
                preserveScroll: true,
                onSuccess: () => setEditing(null),
                onError: setEditErrors,
            },
        );

    const removeItem = (row) =>
        router.delete(route('stock-outs.items.destroy', [event.id, row.id]), {
            preserveScroll: true,
        });

    const closeConfirm = () => {
        setConfirm(null);
        setActionError(null);
        setReturnNote('');
    };

    const runAction = () => {
        const name = confirm;
        const post = () =>
            router.post(
                route(`stock-outs.${name}`, event.id),
                name === 'return' ? { review_note: returnNote } : {},
                {
                    preserveScroll: true,
                    onStart: () => setProcessing(true),
                    onFinish: () => setProcessing(false),
                    onSuccess: closeConfirm,
                    onError: (errors) =>
                        setActionError(
                            errors.event ??
                                errors.reason ??
                                errors.disposal ??
                                errors.review_note ??
                                'Gagal memproses barang keluar.',
                        ),
                },
            );

        // The data above is saved first, so submitting or completing never
        // drops a reason or destruction details typed in but not saved.
        if ((name === 'submit' || name === 'complete') && canEdit) {
            header.patch(route('stock-outs.update', event.id), {
                preserveScroll: true,
                onSuccess: () => {
                    header.setDefaults();
                    post();
                },
                onError: () =>
                    setActionError(
                        'Data barang keluar belum valid. Periksa isian di bagian Data Barang Keluar.',
                    ),
            });

            return;
        }

        post();
    };

    const reasonLabel = (reason) => (reason ? reasons[reason] : '-');
    const dateLabel = (reason) =>
        reason === DISPOSAL ? 'Tanggal Pemusnahan' : 'Tanggal Keluar';

    return (
        <>
            <Head title={`Barang Keluar ${event.number}`} />

            <AdminLayout>
                <div className="mx-auto max-w-5xl">
                    <BackButton link={route('stock-outs.index')} />

                    <div className="mt-5 flex flex-wrap items-center gap-3">
                        <Heading>Barang Keluar {event.number}</Heading>
                        <span
                            className={`${badgeClass} ${statusClass[event.status]}`}
                        >
                            {statuses[event.status]}
                        </span>
                        {hasReport && (
                            <div className="ml-auto flex flex-wrap items-center gap-2">
                                <Button
                                    outline
                                    className="cursor-pointer"
                                    // A plain page in a new tab that opens the print dialog.
                                    onClick={() =>
                                        window.open(
                                            route(
                                                'stock-outs.disposal-report',
                                                event.id,
                                            ),
                                            '_blank',
                                            'noopener',
                                        )
                                    }
                                >
                                    <PrinterIcon />
                                    Cetak Berita Acara
                                </Button>
                                <Button
                                    plain
                                    className="cursor-pointer"
                                    // An attachment: the browser downloads it and stays here.
                                    onClick={() =>
                                        window.location.assign(
                                            route(
                                                'stock-outs.disposal-report.pdf',
                                                event.id,
                                            ),
                                        )
                                    }
                                >
                                    <ArrowDownTrayIcon />
                                    PDF
                                </Button>
                            </div>
                        )}
                    </div>
                    {canHaveReport && !hasReport && (
                        <p className="mt-2 text-xs text-zinc-500 dark:text-zinc-400">
                            Berita acara bisa dicetak setelah{' '}
                            {reportMissing.join(', ')} diisi
                            {canEdit ? ' dan disimpan' : ''}.
                        </p>
                    )}
                    {hasReport && isOpen && (
                        <p className="mt-2 text-xs text-zinc-500 dark:text-zinc-400">
                            Berita acara dicetak sebagai DRAFT sampai barang
                            keluar diselesaikan, dari data yang sudah disimpan
                            {canEdit && header.isDirty
                                ? '. Klik Simpan Data dulu agar perubahan ikut tercetak.'
                                : '.'}
                        </p>
                    )}

                    {success && (
                        <p
                            role="status"
                            className="mt-3 text-sm font-medium text-green-600 dark:text-green-400"
                        >
                            {success}
                        </p>
                    )}
                    <InputError
                        message={
                            item.errors.event ??
                            header.errors.event ??
                            undefined
                        }
                        className="mt-3"
                    />

                    {isWaiting && (
                        <div
                            className="mt-3 border-l-4 border-blue-500 bg-blue-50 p-3 text-sm text-blue-900 dark:bg-blue-950/40 dark:text-blue-200"
                            role="status"
                        >
                            <p className="font-semibold">
                                Menunggu persetujuan admin
                            </p>
                            <p className="mt-1">
                                Diajukan oleh {event.review_requester ?? '-'}
                                {event.review_requested_at &&
                                    ` pada ${formatDateWithTime(event.review_requested_at)}`}
                                .{' '}
                                {isAdmin
                                    ? 'Periksa batch dan jumlahnya, lengkapi data pemusnahan bila perlu, lalu setujui atau kembalikan ke kasir.'
                                    : 'Stok berkurang setelah admin menyetujui. Barang keluar ini tidak bisa diubah lagi.'}
                            </p>
                        </div>
                    )}

                    {isDraft && event.review_note && (
                        <div
                            className="mt-3 border-l-4 border-amber-500 bg-amber-50 p-3 text-sm text-amber-900 dark:bg-amber-950/40 dark:text-amber-200"
                            role="status"
                        >
                            <p className="font-semibold">
                                Dikembalikan oleh admin
                            </p>
                            <p className="mt-1 whitespace-pre-line">
                                {event.review_note}
                            </p>
                        </div>
                    )}

                    {isDraft && !isAdmin && (
                        <p className="mt-3 text-sm text-zinc-600 dark:text-zinc-400">
                            Pilih alasan dan batch yang keluar. Setelah selesai,
                            ajukan ke admin; stok berkurang saat admin
                            menyetujui.
                        </p>
                    )}

                    <div className="mt-6 space-y-5">
                        <Section title="Data Barang Keluar">
                            {canEdit ? (
                                <form onSubmit={saveHeader}>
                                    <div className="grid gap-x-5 gap-y-4 sm:grid-cols-2">
                                        <Field
                                            label="Alasan"
                                            htmlFor="reason"
                                            required
                                            error={
                                                header.errors.reason ??
                                                item.errors.reason
                                            }
                                        >
                                            <Select
                                                id="reason"
                                                value={header.data.reason}
                                                onChange={(e) =>
                                                    header.setData(
                                                        'reason',
                                                        e.target.value,
                                                    )
                                                }
                                            >
                                                <option value="">
                                                    Pilih alasan
                                                </option>
                                                {Object.entries(reasons).map(
                                                    ([value, label]) => (
                                                        <option
                                                            key={value}
                                                            value={value}
                                                        >
                                                            {label}
                                                        </option>
                                                    ),
                                                )}
                                            </Select>
                                        </Field>
                                        <Field
                                            label={dateLabel(
                                                header.data.reason,
                                            )}
                                            htmlFor="event_date"
                                            required
                                            error={header.errors.event_date}
                                        >
                                            <Input
                                                id="event_date"
                                                type="date"
                                                value={header.data.event_date}
                                                onChange={(e) =>
                                                    header.setData(
                                                        'event_date',
                                                        e.target.value,
                                                    )
                                                }
                                            />
                                        </Field>
                                        <Field
                                            className="sm:col-span-2"
                                            label="Catatan"
                                            htmlFor="note"
                                            error={header.errors.note}
                                        >
                                            <Textarea
                                                id="note"
                                                rows={2}
                                                maxLength={255}
                                                resizable={false}
                                                value={header.data.note}
                                                onChange={(e) =>
                                                    header.setData(
                                                        'note',
                                                        e.target.value,
                                                    )
                                                }
                                            />
                                        </Field>
                                    </div>

                                    {isDisposal && (
                                        <div className="mt-6 border-t border-zinc-950/10 pt-5 dark:border-white/10">
                                            <p className="text-sm font-semibold text-zinc-900 dark:text-zinc-100">
                                                Data Pemusnahan
                                            </p>
                                            <p className="mt-1 text-xs text-zinc-500 dark:text-zinc-400">
                                                Untuk berita acara pemusnahan.
                                                Boleh dikosongkan, tetapi berita
                                                acara baru bisa dicetak setelah
                                                tempat, apoteker penanggung
                                                jawab, dan minimal satu saksi
                                                diisi.
                                            </p>
                                            <InputError
                                                message={header.errors.disposal}
                                                className="mt-2"
                                            />
                                            <div className="mt-4 grid gap-x-5 gap-y-4 sm:grid-cols-2">
                                                <Field
                                                    label="Cara Pemusnahan"
                                                    htmlFor="disposal_method"
                                                    error={
                                                        header.errors[
                                                            'disposal.method'
                                                        ]
                                                    }
                                                >
                                                    <Input
                                                        id="disposal_method"
                                                        list="disposal-methods"
                                                        maxLength={100}
                                                        value={
                                                            header.data.disposal
                                                                .method
                                                        }
                                                        onChange={(e) =>
                                                            setDisposal(
                                                                'method',
                                                                e.target.value,
                                                            )
                                                        }
                                                    />
                                                    <datalist id="disposal-methods">
                                                        {DISPOSAL_METHODS.map(
                                                            (method) => (
                                                                <option
                                                                    key={method}
                                                                    value={
                                                                        method
                                                                    }
                                                                />
                                                            ),
                                                        )}
                                                    </datalist>
                                                </Field>
                                                <Field
                                                    label="Tempat Pemusnahan"
                                                    htmlFor="disposal_place"
                                                    error={
                                                        header.errors[
                                                            'disposal.place'
                                                        ]
                                                    }
                                                >
                                                    <Input
                                                        id="disposal_place"
                                                        maxLength={150}
                                                        value={
                                                            header.data.disposal
                                                                .place
                                                        }
                                                        onChange={(e) =>
                                                            setDisposal(
                                                                'place',
                                                                e.target.value,
                                                            )
                                                        }
                                                    />
                                                </Field>
                                                <Field
                                                    label="Apoteker Penanggung Jawab"
                                                    htmlFor="pharmacist_id"
                                                    className="sm:col-span-2"
                                                    error={
                                                        header.errors[
                                                            'disposal.pharmacist_id'
                                                        ]
                                                    }
                                                >
                                                    <Select
                                                        id="pharmacist_id"
                                                        value={
                                                            header.data.disposal
                                                                .pharmacist_id
                                                        }
                                                        onChange={(e) =>
                                                            setDisposal(
                                                                'pharmacist_id',
                                                                e.target.value,
                                                            )
                                                        }
                                                    >
                                                        <option value="">
                                                            Pilih apoteker
                                                        </option>
                                                        {pharmacists.map(
                                                            (pharmacist) => (
                                                                <option
                                                                    key={
                                                                        pharmacist.id
                                                                    }
                                                                    value={
                                                                        pharmacist.id
                                                                    }
                                                                >
                                                                    {pharmacistLabel(
                                                                        pharmacist,
                                                                    )}
                                                                </option>
                                                            ),
                                                        )}
                                                    </Select>
                                                    {pharmacists.length ===
                                                        0 && (
                                                        <p className="mt-2 text-xs text-zinc-500 dark:text-zinc-400">
                                                            Belum ada data
                                                            apoteker.{' '}
                                                            {isAdmin
                                                                ? 'Tambahkan di menu Administrasi → Apoteker.'
                                                                : 'Minta admin menambahkannya di menu Apoteker.'}
                                                        </p>
                                                    )}
                                                </Field>
                                            </div>

                                            <p className="mt-5 text-sm font-medium text-zinc-900 dark:text-zinc-100">
                                                Saksi
                                            </p>
                                            <InputError
                                                message={
                                                    header.errors[
                                                        'disposal.witnesses'
                                                    ]
                                                }
                                                className="mt-2"
                                            />
                                            <div className="mt-2 space-y-3">
                                                {header.data.disposal.witnesses.map(
                                                    (witness, index) => (
                                                        <div
                                                            key={index}
                                                            className="flex items-start gap-3"
                                                        >
                                                            <div className="grid flex-1 gap-3 sm:grid-cols-2">
                                                                <div>
                                                                    <Input
                                                                        aria-label={`Nama saksi ${index + 1}`}
                                                                        placeholder="Nama saksi"
                                                                        maxLength={
                                                                            100
                                                                        }
                                                                        value={
                                                                            witness.name
                                                                        }
                                                                        onChange={(
                                                                            e,
                                                                        ) =>
                                                                            setWitness(
                                                                                index,
                                                                                'name',
                                                                                e
                                                                                    .target
                                                                                    .value,
                                                                            )
                                                                        }
                                                                    />
                                                                    <InputError
                                                                        message={
                                                                            header
                                                                                .errors[
                                                                                `disposal.witnesses.${index}.name`
                                                                            ]
                                                                        }
                                                                        className="mt-1"
                                                                    />
                                                                </div>
                                                                <div>
                                                                    <Input
                                                                        aria-label={`Jabatan saksi ${index + 1}`}
                                                                        placeholder="Jabatan"
                                                                        maxLength={
                                                                            100
                                                                        }
                                                                        value={
                                                                            witness.position
                                                                        }
                                                                        onChange={(
                                                                            e,
                                                                        ) =>
                                                                            setWitness(
                                                                                index,
                                                                                'position',
                                                                                e
                                                                                    .target
                                                                                    .value,
                                                                            )
                                                                        }
                                                                    />
                                                                    <InputError
                                                                        message={
                                                                            header
                                                                                .errors[
                                                                                `disposal.witnesses.${index}.position`
                                                                            ]
                                                                        }
                                                                        className="mt-1"
                                                                    />
                                                                </div>
                                                            </div>
                                                            <Button
                                                                type="button"
                                                                outline
                                                                className="size-9 shrink-0 cursor-pointer !p-0 text-red-500"
                                                                aria-label={`Hapus saksi ${index + 1}`}
                                                                title="Hapus saksi"
                                                                onClick={() =>
                                                                    removeWitness(
                                                                        index,
                                                                    )
                                                                }
                                                            >
                                                                <TrashIcon
                                                                    aria-hidden="true"
                                                                    className="size-4"
                                                                />
                                                            </Button>
                                                        </div>
                                                    ),
                                                )}
                                            </div>
                                            {header.data.disposal.witnesses
                                                .length < maxWitnesses && (
                                                <Button
                                                    type="button"
                                                    outline
                                                    className="mt-3 cursor-pointer"
                                                    onClick={addWitness}
                                                >
                                                    Tambah Saksi
                                                </Button>
                                            )}
                                        </div>
                                    )}

                                    <Button
                                        type="submit"
                                        className="mt-5 cursor-pointer"
                                        disabled={header.processing}
                                    >
                                        Simpan Data
                                    </Button>
                                </form>
                            ) : (
                                <>
                                    <Details
                                        rows={[
                                            [
                                                'Alasan',
                                                reasonLabel(event.reason),
                                            ],
                                            [
                                                dateLabel(event.reason),
                                                formatDate(event.event_date),
                                            ],
                                            ['Petugas', event.user?.name],
                                            [
                                                'Diselesaikan',
                                                event.completed_at
                                                    ? formatDateWithTime(
                                                          event.completed_at,
                                                      )
                                                    : null,
                                            ],
                                            ['Catatan', event.note, true],
                                        ]}
                                    />
                                    {savedIsDisposal && (
                                        <div className="mt-5 border-t border-zinc-950/10 pt-5 dark:border-white/10">
                                            <p className="mb-3 text-sm font-semibold text-zinc-900 dark:text-zinc-100">
                                                Data Pemusnahan
                                            </p>
                                            <Details
                                                rows={[
                                                    [
                                                        'Cara Pemusnahan',
                                                        event.disposal?.method,
                                                    ],
                                                    [
                                                        'Tempat Pemusnahan',
                                                        event.disposal?.place,
                                                    ],
                                                    [
                                                        'Apoteker Penanggung Jawab',
                                                        event.disposal
                                                            ?.pharmacist_name,
                                                    ],
                                                    [
                                                        'Nomor SIPA',
                                                        event.disposal
                                                            ?.pharmacist_license,
                                                    ],
                                                    [
                                                        'Saksi',
                                                        (
                                                            event.disposal
                                                                ?.witnesses ??
                                                            []
                                                        )
                                                            .map((witness) =>
                                                                witness.position
                                                                    ? `${witness.name} (${witness.position})`
                                                                    : witness.name,
                                                            )
                                                            .join('\n'),
                                                        true,
                                                    ],
                                                ]}
                                            />
                                        </div>
                                    )}
                                </>
                            )}
                        </Section>

                        {canEdit && (
                            <Section title="Tambah Batch">
                                <form onSubmit={addItem}>
                                    <div className="grid gap-x-5 gap-y-4 sm:grid-cols-2 lg:grid-cols-3">
                                        <Field
                                            className="sm:col-span-2 lg:col-span-3"
                                            label="Produk"
                                            htmlFor="product"
                                            required
                                        >
                                            <ProductSelect
                                                ref={productSelectRef}
                                                includeInactive={isAdmin}
                                                onChange={chooseProduct}
                                            />
                                            {product && (
                                                <p className="mt-2 text-xs text-zinc-500 dark:text-zinc-400">
                                                    Stok saat ini:{' '}
                                                    {product.stock}{' '}
                                                    {product.unit}
                                                    {formatStockBreakdown(
                                                        product.stock,
                                                        product.unit,
                                                        product.packages,
                                                    ) &&
                                                        ` (= ${formatStockBreakdown(product.stock, product.unit, product.packages)})`}
                                                </p>
                                            )}
                                        </Field>
                                        <Field
                                            className="sm:col-span-2 lg:col-span-1"
                                            label="Batch"
                                            htmlFor="product_batch_id"
                                            required
                                            error={item.errors.product_batch_id}
                                        >
                                            <Select
                                                id="product_batch_id"
                                                disabled={
                                                    !batches?.length ||
                                                    loadingBatches
                                                }
                                                value={
                                                    item.data.product_batch_id
                                                }
                                                onChange={(e) =>
                                                    item.setData(
                                                        'product_batch_id',
                                                        e.target.value,
                                                    )
                                                }
                                            >
                                                <option value="">
                                                    {loadingBatches
                                                        ? 'Memuat batch...'
                                                        : batches === null
                                                          ? 'Pilih produk dulu'
                                                          : batches.length === 0
                                                            ? 'Tidak ada batch berstok'
                                                            : 'Pilih batch'}
                                                </option>
                                                {(batches ?? []).map(
                                                    (batch) => (
                                                        <option
                                                            key={batch.id}
                                                            value={batch.id}
                                                            disabled={
                                                                batch.in_event
                                                            }
                                                        >
                                                            {batch.batch_number}{' '}
                                                            · ED{' '}
                                                            {batch.expire_date
                                                                ? formatDate(
                                                                      batch.expire_date,
                                                                  )
                                                                : '-'}{' '}
                                                            · stok {batch.stock}
                                                            {batch.in_event
                                                                ? ' (sudah di daftar)'
                                                                : ''}
                                                        </option>
                                                    ),
                                                )}
                                            </Select>
                                        </Field>
                                        <Field
                                            label={
                                                product
                                                    ? `Jumlah (${product.unit})`
                                                    : 'Jumlah'
                                            }
                                            htmlFor="quantity"
                                            error={item.errors.quantity}
                                        >
                                            <Input
                                                id="quantity"
                                                type="number"
                                                min="1"
                                                max={chosenBatch?.stock}
                                                placeholder={
                                                    chosenBatch
                                                        ? `Semua stok (${chosenBatch.stock})`
                                                        : ''
                                                }
                                                value={item.data.quantity}
                                                onChange={(e) =>
                                                    item.setData(
                                                        'quantity',
                                                        e.target.value,
                                                    )
                                                }
                                            />
                                            {product &&
                                                Number(item.data.quantity) >
                                                    0 &&
                                                formatStockBreakdown(
                                                    item.data.quantity,
                                                    product.unit,
                                                    product.packages,
                                                ) && (
                                                    <p className="mt-1 text-xs text-zinc-500 dark:text-zinc-400">
                                                        ={' '}
                                                        {formatStockBreakdown(
                                                            item.data.quantity,
                                                            product.unit,
                                                            product.packages,
                                                        )}
                                                    </p>
                                                )}
                                            <p className="mt-1 text-xs text-zinc-500 dark:text-zinc-400">
                                                Kosongkan untuk mengeluarkan
                                                seluruh stok batch.
                                            </p>
                                        </Field>
                                        <Field
                                            label="Catatan (opsional)"
                                            htmlFor="item_note"
                                            error={item.errors.note}
                                        >
                                            <Input
                                                id="item_note"
                                                maxLength={255}
                                                value={item.data.note}
                                                onChange={(e) =>
                                                    item.setData(
                                                        'note',
                                                        e.target.value,
                                                    )
                                                }
                                            />
                                        </Field>
                                    </div>
                                    <InputError
                                        message={item.errors.batch}
                                        className="mt-3"
                                    />
                                    <Button
                                        type="submit"
                                        className="mt-4 cursor-pointer"
                                        disabled={
                                            item.processing ||
                                            !item.data.product_batch_id
                                        }
                                    >
                                        Tambah ke Daftar
                                    </Button>
                                </form>
                            </Section>
                        )}

                        <Section title={`Daftar Batch (${event.items.length})`}>
                            {event.items.length === 0 ? (
                                <p className="text-sm text-zinc-500 dark:text-zinc-400">
                                    Belum ada batch.
                                </p>
                            ) : (
                                <Table className="[--gutter:theme(spacing.4)]">
                                    <TableHead>
                                        <TableRow>
                                            <TableHeader>#</TableHeader>
                                            <TableHeader>Produk</TableHeader>
                                            <TableHeader>Batch</TableHeader>
                                            <TableHeader>Expire</TableHeader>
                                            {isOpen && (
                                                <TableHeader className="text-right">
                                                    Stok Batch
                                                </TableHeader>
                                            )}
                                            <TableHeader className="text-right">
                                                Jumlah Keluar
                                            </TableHeader>
                                            <TableHeader>Catatan</TableHeader>
                                            {isAdmin && (
                                                <>
                                                    <TableHeader className="text-right">
                                                        Harga Beli
                                                    </TableHeader>
                                                    <TableHeader className="text-right">
                                                        Nilai
                                                    </TableHeader>
                                                </>
                                            )}
                                            {canEdit && (
                                                <TableHeader className="w-px">
                                                    <span className="sr-only">
                                                        Aksi
                                                    </span>
                                                </TableHeader>
                                            )}
                                        </TableRow>
                                    </TableHead>
                                    <TableBody>
                                        {event.items.map((row, index) => {
                                            const isEditing =
                                                editing?.id === row.id;
                                            const short =
                                                isOpen &&
                                                row.batch_stock < row.quantity;

                                            return (
                                                <TableRow key={row.id}>
                                                    <TableCell className="text-zinc-500 dark:text-zinc-400">
                                                        {index + 1}
                                                    </TableCell>
                                                    <TableCell className="font-medium">
                                                        {row.product?.name}
                                                    </TableCell>
                                                    <TableCell>
                                                        {row.batch_number}
                                                    </TableCell>
                                                    <TableCell
                                                        className={
                                                            row.expire_date &&
                                                            isExpired(
                                                                row.expire_date,
                                                            )
                                                                ? 'text-red-600 dark:text-red-400'
                                                                : undefined
                                                        }
                                                    >
                                                        {row.expire_date
                                                            ? formatDate(
                                                                  row.expire_date,
                                                              )
                                                            : '-'}
                                                    </TableCell>
                                                    {isOpen && (
                                                        <TableCell className="text-right">
                                                            {row.batch_stock}
                                                            <RowBreakdown
                                                                row={row}
                                                                quantity={
                                                                    row.batch_stock
                                                                }
                                                            />
                                                        </TableCell>
                                                    )}
                                                    <TableCell className="text-right">
                                                        {isEditing ? (
                                                            <>
                                                                <Input
                                                                    type="number"
                                                                    min="1"
                                                                    aria-label={`Jumlah keluar ${row.product?.name}`}
                                                                    className="w-24"
                                                                    value={
                                                                        editing.quantity
                                                                    }
                                                                    onChange={(
                                                                        e,
                                                                    ) =>
                                                                        setEditing(
                                                                            {
                                                                                ...editing,
                                                                                quantity:
                                                                                    e
                                                                                        .target
                                                                                        .value,
                                                                            },
                                                                        )
                                                                    }
                                                                />
                                                                <InputError
                                                                    message={
                                                                        editErrors.quantity
                                                                    }
                                                                    className="mt-1"
                                                                />
                                                            </>
                                                        ) : (
                                                            <>
                                                                {row.quantity}{' '}
                                                                {
                                                                    row.product
                                                                        ?.unit
                                                                }
                                                                <RowBreakdown
                                                                    row={row}
                                                                    quantity={
                                                                        row.quantity
                                                                    }
                                                                />
                                                                {short && (
                                                                    <p className="mt-1 text-xs font-medium text-red-600 dark:text-red-400">
                                                                        Melebihi
                                                                        stok
                                                                        batch
                                                                    </p>
                                                                )}
                                                            </>
                                                        )}
                                                    </TableCell>
                                                    <TableCell className="max-w-48 whitespace-normal">
                                                        {isEditing ? (
                                                            <>
                                                                <Input
                                                                    aria-label={`Catatan ${row.product?.name}`}
                                                                    maxLength={
                                                                        255
                                                                    }
                                                                    value={
                                                                        editing.note
                                                                    }
                                                                    onChange={(
                                                                        e,
                                                                    ) =>
                                                                        setEditing(
                                                                            {
                                                                                ...editing,
                                                                                note: e
                                                                                    .target
                                                                                    .value,
                                                                            },
                                                                        )
                                                                    }
                                                                />
                                                                <InputError
                                                                    message={
                                                                        editErrors.note ??
                                                                        editErrors.event
                                                                    }
                                                                    className="mt-1"
                                                                />
                                                            </>
                                                        ) : (
                                                            row.note || '-'
                                                        )}
                                                    </TableCell>
                                                    {isAdmin && (
                                                        <>
                                                            <TableCell className="text-right">
                                                                {formatRupiah(
                                                                    row.purchase_price,
                                                                )}
                                                            </TableCell>
                                                            <TableCell className="text-right">
                                                                {formatRupiah(
                                                                    row.subtotal,
                                                                )}
                                                            </TableCell>
                                                        </>
                                                    )}
                                                    {canEdit && (
                                                        <TableCell className="w-px">
                                                            <div className="inline-flex items-center gap-2">
                                                                {isEditing ? (
                                                                    <>
                                                                        <Button
                                                                            outline
                                                                            className="size-9 shrink-0 cursor-pointer !p-0 text-green-600"
                                                                            aria-label={`Simpan ${row.product?.name}`}
                                                                            title="Simpan"
                                                                            onClick={
                                                                                saveEdit
                                                                            }
                                                                        >
                                                                            <CheckIcon
                                                                                aria-hidden="true"
                                                                                className="size-4"
                                                                            />
                                                                        </Button>
                                                                        <Button
                                                                            outline
                                                                            className="size-9 shrink-0 cursor-pointer !p-0"
                                                                            aria-label="Batal ubah"
                                                                            title="Batal ubah"
                                                                            onClick={() =>
                                                                                setEditing(
                                                                                    null,
                                                                                )
                                                                            }
                                                                        >
                                                                            <XMarkIcon
                                                                                aria-hidden="true"
                                                                                className="size-4"
                                                                            />
                                                                        </Button>
                                                                    </>
                                                                ) : (
                                                                    <>
                                                                        <Button
                                                                            outline
                                                                            disabled={
                                                                                editing !==
                                                                                null
                                                                            }
                                                                            className="size-9 shrink-0 cursor-pointer !p-0"
                                                                            aria-label={`Ubah ${row.product?.name}`}
                                                                            title="Ubah jumlah atau catatan"
                                                                            onClick={() =>
                                                                                startEdit(
                                                                                    row,
                                                                                )
                                                                            }
                                                                        >
                                                                            <PencilSquareIcon
                                                                                aria-hidden="true"
                                                                                className="size-4"
                                                                            />
                                                                        </Button>
                                                                        <Button
                                                                            outline
                                                                            disabled={
                                                                                editing !==
                                                                                null
                                                                            }
                                                                            className="size-9 shrink-0 cursor-pointer !p-0 text-red-500"
                                                                            aria-label={`Hapus ${row.product?.name}`}
                                                                            title="Hapus batch dari daftar"
                                                                            onClick={() =>
                                                                                removeItem(
                                                                                    row,
                                                                                )
                                                                            }
                                                                        >
                                                                            <TrashIcon
                                                                                aria-hidden="true"
                                                                                className="size-4"
                                                                            />
                                                                        </Button>
                                                                    </>
                                                                )}
                                                            </div>
                                                        </TableCell>
                                                    )}
                                                </TableRow>
                                            );
                                        })}
                                    </TableBody>
                                </Table>
                            )}
                            {event.items.length > 0 && (
                                <div className="mt-4 text-right text-sm font-semibold">
                                    <p>
                                        Total jumlah keluar: {summary.quantity}
                                    </p>
                                    {isAdmin && (
                                        <p className="mt-1">
                                            Nilai kerugian:{' '}
                                            {formatRupiah(summary.value)}
                                            {isOpen && (
                                                <span className="font-normal text-zinc-500 dark:text-zinc-400">
                                                    {' '}
                                                    (harga beli batch saat ini)
                                                </span>
                                            )}
                                        </p>
                                    )}
                                </div>
                            )}
                        </Section>

                        {isOpen && (
                            <div className="flex flex-wrap justify-end gap-3">
                                {(isAdmin || isDraft) && (
                                    <Button
                                        outline
                                        className="cursor-pointer text-red-600"
                                        onClick={() => setConfirm('cancel')}
                                    >
                                        {isWaiting
                                            ? 'Batalkan Barang Keluar'
                                            : 'Batalkan Draft'}
                                    </Button>
                                )}
                                {isAdmin && isWaiting && (
                                    <Button
                                        outline
                                        className="cursor-pointer"
                                        onClick={() => setConfirm('return')}
                                    >
                                        Kembalikan ke Kasir
                                    </Button>
                                )}
                                {isDraft && !isAdmin && (
                                    <Button
                                        className="cursor-pointer"
                                        disabled={event.items.length === 0}
                                        onClick={() => setConfirm('submit')}
                                    >
                                        Ajukan ke Admin
                                    </Button>
                                )}
                                {isAdmin && (
                                    <Button
                                        className="cursor-pointer"
                                        disabled={event.items.length === 0}
                                        onClick={() => setConfirm('complete')}
                                    >
                                        {isWaiting
                                            ? 'Setujui & Selesaikan'
                                            : 'Selesaikan Barang Keluar'}
                                    </Button>
                                )}
                            </div>
                        )}
                    </div>
                </div>
            </AdminLayout>

            <Dialog open={confirm !== null} onClose={closeConfirm}>
                <DialogTitle>
                    {confirm === 'complete' &&
                        (isWaiting
                            ? 'Setujui Barang Keluar?'
                            : 'Selesaikan Barang Keluar?')}
                    {confirm === 'submit' && 'Ajukan ke Admin?'}
                    {confirm === 'return' && 'Kembalikan ke Kasir?'}
                    {confirm === 'cancel' &&
                        (isWaiting
                            ? 'Batalkan Barang Keluar?'
                            : 'Batalkan Draft?')}
                </DialogTitle>
                <DialogBody>
                    <p className="text-sm text-zinc-600 dark:text-zinc-300">
                        {confirm === 'complete' &&
                            `Stok ${event.items.length} batch (total ${summary.quantity}) berkurang sekarang${isAdmin ? `, nilai kerugian ${formatRupiah(summary.value)}` : ''}. Barang keluar ini tidak bisa diubah lagi.`}
                        {confirm === 'submit' &&
                            `${event.items.length} batch diajukan ke admin. Setelah diajukan, barang keluar ini tidak bisa diubah lagi; stok berkurang setelah admin menyetujui.`}
                        {confirm === 'return' &&
                            `Barang keluar dikembalikan ke ${event.user?.name ?? 'kasir'} sebagai draft untuk diperbaiki. Stok tidak berubah.`}
                        {confirm === 'cancel' &&
                            'Barang keluar dibatalkan dan tidak mengubah stok. Yang sudah dibatalkan tidak bisa dibuka lagi.'}
                        {(confirm === 'complete' || confirm === 'submit') &&
                            canEdit &&
                            ' Isian di Data Barang Keluar disimpan dulu.'}
                    </p>
                    {confirm === 'return' && (
                        <div className="mt-4">
                            <label
                                htmlFor="review_note"
                                className="mb-2 block text-sm font-medium text-zinc-900 dark:text-zinc-100"
                            >
                                Catatan untuk kasir (opsional)
                            </label>
                            <Textarea
                                id="review_note"
                                rows={3}
                                maxLength={255}
                                resizable={false}
                                value={returnNote}
                                onChange={(e) => setReturnNote(e.target.value)}
                            />
                        </div>
                    )}
                    {actionError && (
                        <p className="mt-3 text-sm font-medium text-red-600 dark:text-red-400">
                            {actionError}
                        </p>
                    )}
                </DialogBody>
                <DialogActions>
                    <Button plain onClick={closeConfirm}>
                        Kembali
                    </Button>
                    <Button
                        className="cursor-pointer"
                        disabled={processing || header.processing}
                        onClick={runAction}
                    >
                        {confirm === 'complete' &&
                            (isWaiting ? 'Ya, Setujui' : 'Ya, Selesaikan')}
                        {confirm === 'submit' && 'Ya, Ajukan'}
                        {confirm === 'return' && 'Ya, Kembalikan'}
                        {confirm === 'cancel' && 'Ya, Batalkan'}
                    </Button>
                </DialogActions>
            </Dialog>
        </>
    );
}
