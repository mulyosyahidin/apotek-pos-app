import RequiredMark from '@/Components/RequiredMark';
import InputError from '@/Components/InputError';
import { Button } from '@/Components/Catalyst/button';
import {
    Dialog,
    DialogActions,
    DialogBody,
    DialogDescription,
    DialogTitle,
} from '@/Components/Catalyst/dialog';
import { Input } from '@/Components/Catalyst/input';
import { Select } from '@/Components/Catalyst/select';
import PriceInput from '@/Pages/Products/Components/PriceInput';
import { formatRupiah } from '@/utils.js';
import { useForm } from '@inertiajs/react';

function Label({ htmlFor, children }) {
    return (
        <label
            htmlFor={htmlFor}
            className="mb-2 block text-sm font-medium text-zinc-900 dark:text-zinc-100"
        >
            {children}
            <RequiredMark />
        </label>
    );
}

const formatNumber = (value) => Number(value).toLocaleString('id-ID');

/**
 * Split the product's base unit into a smaller one, e.g. Strip into 10
 * Tablet: stock is multiplied, purchase prices divided, and the old base
 * unit becomes a package with the current sell prices. units are the active
 * units the product does not use yet; openEvents the numbers of the open
 * events holding the product, which block the split.
 */
export default function SplitBaseUnitDialog({
    open,
    onClose,
    product,
    units,
    openEvents,
}) {
    const form = useForm({
        unit_id: '',
        factor: '',
        general_sell_price: '',
    });

    const oldUnit = product.unit?.name ?? 'satuan dasar';
    const newUnit =
        units.find((unit) => unit.id === Number(form.data.unit_id))?.name ??
        'satuan baru';
    const factor = Number(form.data.factor);
    const validFactor = Number.isInteger(factor) && factor >= 2;
    const blocked = openEvents.length > 0;

    const close = () => {
        form.reset();
        form.clearErrors();
        onClose();
    };

    // A new factor suggests the current sell price shared over the new unit.
    const setFactor = (value) => {
        const next = Number(value);
        const suggested =
            Number.isInteger(next) && next >= 2
                ? Math.ceil(Number(product.general_sell_price) / next)
                : '';

        form.setData((data) => ({
            ...data,
            factor: value,
            general_sell_price:
                data.general_sell_price === '' ||
                Number(data.general_sell_price) ===
                    (validFactor
                        ? Math.ceil(Number(product.general_sell_price) / factor)
                        : null)
                    ? suggested
                    : data.general_sell_price,
        }));
    };

    const submit = (e) => {
        e.preventDefault();
        form.post(route('products.split-base-unit', product.id), {
            preserveScroll: true,
            onSuccess: close,
        });
    };

    return (
        <Dialog open={open} onClose={close} size="xl">
            <form onSubmit={submit}>
                <DialogTitle>Pecah Satuan Dasar</DialogTitle>
                <DialogDescription>
                    Ubah satuan dasar {oldUnit} menjadi satuan yang lebih kecil,
                    misalnya 1 Strip = 10 Tablet. Stok dan harga beli dihitung
                    ulang; {oldUnit} menjadi kemasan dengan harga jualnya saat
                    ini.
                </DialogDescription>
                <DialogBody>
                    {blocked && (
                        <p className="mb-4 rounded-lg bg-yellow-50 p-3 text-sm text-yellow-800 dark:bg-yellow-500/10 dark:text-yellow-200">
                            Produk ini masih ada di {openEvents.join(', ')} yang
                            belum selesai. Selesaikan atau batalkan dulu.
                        </p>
                    )}
                    <div className="grid gap-4 sm:grid-cols-2">
                        <div className="min-w-0">
                            <Label htmlFor="split_unit">
                                Satuan Dasar Baru
                            </Label>
                            <Select
                                id="split_unit"
                                value={form.data.unit_id}
                                onChange={(e) =>
                                    form.setData('unit_id', e.target.value)
                                }
                                aria-invalid={Boolean(form.errors.unit_id)}
                            >
                                <option value="">Pilih Satuan</option>
                                {units.map((unit) => (
                                    <option key={unit.id} value={unit.id}>
                                        {unit.name}
                                    </option>
                                ))}
                            </Select>
                            <InputError
                                message={form.errors.unit_id}
                                className="mt-2"
                            />
                        </div>
                        <div className="min-w-0">
                            <Label htmlFor="split_factor">
                                Isi 1 {oldUnit} ({newUnit})
                            </Label>
                            <Input
                                id="split_factor"
                                type="number"
                                min={2}
                                step={1}
                                value={form.data.factor}
                                onChange={(e) => setFactor(e.target.value)}
                                aria-invalid={Boolean(form.errors.factor)}
                            />
                            <InputError
                                message={form.errors.factor}
                                className="mt-2"
                            />
                        </div>
                        <div className="min-w-0 sm:col-span-2">
                            <Label htmlFor="split_price">
                                Harga Jual Umum per {newUnit}
                            </Label>
                            <PriceInput
                                id="split_price"
                                required
                                value={form.data.general_sell_price}
                                onChange={(e) =>
                                    form.setData(
                                        'general_sell_price',
                                        e.target.value,
                                    )
                                }
                                aria-invalid={Boolean(
                                    form.errors.general_sell_price,
                                )}
                            />
                            <InputError
                                message={form.errors.general_sell_price}
                                className="mt-2"
                            />
                        </div>
                    </div>

                    {validFactor && (
                        <ul className="mt-4 list-disc space-y-1 pl-5 text-sm text-zinc-600 dark:text-zinc-300">
                            <li>
                                Stok {formatNumber(product.stock)} {oldUnit}{' '}
                                menjadi {formatNumber(product.stock * factor)}{' '}
                                {newUnit}, termasuk stok setiap batch.
                            </li>
                            <li>
                                Harga beli{' '}
                                {formatRupiah(product.purchase_price)} per{' '}
                                {oldUnit} menjadi{' '}
                                {formatRupiah(
                                    Math.round(
                                        (Number(product.purchase_price) /
                                            factor) *
                                            100,
                                    ) / 100,
                                )}{' '}
                                per {newUnit}.
                            </li>
                            <li>
                                {oldUnit} menjadi kemasan isi{' '}
                                {formatNumber(factor)} {newUnit} dengan harga
                                jual {formatRupiah(product.general_sell_price)}{' '}
                                dan harga per tipe pembeli saat ini.
                            </li>
                            {product.packages.length > 0 && (
                                <li>
                                    Isi kemasan lain dikali{' '}
                                    {formatNumber(factor)}, misalnya{' '}
                                    {product.packages[0].unit?.name} ={' '}
                                    {formatNumber(
                                        product.packages[0].factor * factor,
                                    )}{' '}
                                    {newUnit}.
                                </li>
                            )}
                            <li>
                                Harga {newUnit} per tipe pembeli mengikuti harga
                                jual umum; atur lewat Edit Produk bila perlu.
                            </li>
                            <li>
                                Penjualan, penerimaan, dan riwayat stok yang
                                sudah ada tetap tercatat dalam satuan lamanya.
                            </li>
                        </ul>
                    )}
                </DialogBody>
                <DialogActions>
                    <Button plain className="cursor-pointer" onClick={close}>
                        Batal
                    </Button>
                    <Button
                        type="submit"
                        className="cursor-pointer"
                        disabled={form.processing || blocked}
                    >
                        Pecah Satuan
                    </Button>
                </DialogActions>
            </form>
        </Dialog>
    );
}
