import RequiredMark from '@/Components/RequiredMark';
import { Button } from '@/Components/Catalyst/button';
import { Input } from '@/Components/Catalyst/input';
import { Select } from '@/Components/Catalyst/select';
import InputError from '@/Components/InputError';
import PriceInput from '@/Pages/Products/Components/PriceInput';
import SellPriceFields from '@/Pages/Products/Components/SellPriceFields';
import { formatRupiah } from '@/utils.js';
import { PlusIcon, TrashIcon } from '@heroicons/react/16/solid';

const MAX_PACKAGES = 10;

function Label({ htmlFor, children, required = false }) {
    return (
        <label
            htmlFor={htmlFor}
            className="mb-2 block text-sm font-medium text-zinc-900 dark:text-zinc-100"
        >
            {children}
            {required && <RequiredMark />}
        </label>
    );
}

/**
 * The packages (kemasan) of a product: other units holding a whole number of
 * its base unit, each with its own sell prices, e.g. Box = 100 Tablet. Rows
 * are { id, unit_id, factor, general_sell_price, is_active, prices }; a row
 * without id is a new package. Stock stays counted in the base unit.
 */
export default function PackageFields({
    rows,
    onChange,
    errors,
    units,
    baseUnitId,
    baseSellPrice,
    customerTypes,
}) {
    const baseUnit = units.find((unit) => unit.id === Number(baseUnitId));
    const usedUnitIds = rows.map((row) => Number(row.unit_id));

    const updateRow = (index, changes) =>
        onChange(
            rows.map((row, i) => (i === index ? { ...row, ...changes } : row)),
        );

    const addRow = () =>
        onChange([
            ...rows,
            {
                id: null,
                unit_id: '',
                factor: '',
                general_sell_price: '',
                is_active: true,
                prices: [],
            },
        ]);

    const removeRow = (index) => onChange(rows.filter((_, i) => i !== index));

    return (
        <div>
            <p className="text-xs text-zinc-500 dark:text-zinc-400">
                Opsional. Satuan lain untuk menjual atau menerima produk ini,
                misalnya Box berisi 100{' '}
                {baseUnit ? baseUnit.name : 'satuan dasar'}. Stok tetap dihitung
                dalam satuan dasar
                {baseUnit ? ` (${baseUnit.name})` : ''}.
            </p>

            <div className="mt-4 space-y-4">
                {rows.map((row, index) => {
                    const error = (field) =>
                        errors[`packages.${index}.${field}`];
                    // The row's own unit plus the units no other row or the
                    // base unit uses.
                    const options = units.filter(
                        (unit) =>
                            unit.id === Number(row.unit_id) ||
                            (unit.id !== Number(baseUnitId) &&
                                !usedUnitIds.includes(unit.id)),
                    );
                    const unitName =
                        units.find((unit) => unit.id === Number(row.unit_id))
                            ?.name ?? 'kemasan';
                    const factor = Number(row.factor);
                    const price = Number(row.general_sell_price);
                    // What one base unit costs when bought in this package.
                    const perBase =
                        factor > 0 && price > 0 ? price / factor : null;

                    return (
                        <div
                            key={row.id ?? `new-${index}`}
                            className="rounded-lg border border-zinc-950/10 p-4 dark:border-white/10"
                        >
                            <div className="flex items-center justify-between gap-3">
                                <p className="text-sm font-medium text-zinc-900 dark:text-zinc-100">
                                    Kemasan {index + 1}
                                </p>
                                <Button
                                    type="button"
                                    outline
                                    className="size-9 cursor-pointer !p-0 text-red-500"
                                    aria-label={`Hapus kemasan ${index + 1}`}
                                    title="Hapus kemasan"
                                    onClick={() => removeRow(index)}
                                >
                                    <TrashIcon className="size-4" />
                                </Button>
                            </div>

                            <div className="mt-3 grid gap-x-5 gap-y-4 sm:grid-cols-2 lg:grid-cols-4">
                                <div className="min-w-0">
                                    <Label
                                        htmlFor={`package-${index}-unit`}
                                        required
                                    >
                                        Satuan
                                    </Label>
                                    <Select
                                        id={`package-${index}-unit`}
                                        value={row.unit_id}
                                        onChange={(e) =>
                                            updateRow(index, {
                                                unit_id: e.target.value
                                                    ? Number(e.target.value)
                                                    : '',
                                            })
                                        }
                                        aria-invalid={Boolean(error('unit_id'))}
                                    >
                                        <option value="">Pilih Satuan</option>
                                        {options.map((unit) => (
                                            <option
                                                key={unit.id}
                                                value={unit.id}
                                            >
                                                {unit.name}
                                                {unit.is_active
                                                    ? ''
                                                    : ' (nonaktif)'}
                                            </option>
                                        ))}
                                    </Select>
                                    <InputError
                                        message={error('unit_id')}
                                        className="mt-2"
                                    />
                                </div>
                                <div className="min-w-0">
                                    <Label
                                        htmlFor={`package-${index}-factor`}
                                        required
                                    >
                                        Isi ({baseUnit?.name ?? 'satuan dasar'})
                                    </Label>
                                    <Input
                                        id={`package-${index}-factor`}
                                        type="number"
                                        min={2}
                                        step={1}
                                        value={row.factor}
                                        onChange={(e) =>
                                            updateRow(index, {
                                                factor: e.target.value,
                                            })
                                        }
                                        aria-invalid={Boolean(error('factor'))}
                                    />
                                    {factor > 1 && baseUnit && (
                                        <p className="mt-2 text-xs text-zinc-500 dark:text-zinc-400">
                                            1 {unitName} ={' '}
                                            {factor.toLocaleString('id-ID')}{' '}
                                            {baseUnit.name}
                                        </p>
                                    )}
                                    <InputError
                                        message={error('factor')}
                                        className="mt-2"
                                    />
                                </div>
                                <div className="min-w-0">
                                    <Label
                                        htmlFor={`package-${index}-price`}
                                        required
                                    >
                                        Harga Jual Umum
                                    </Label>
                                    <PriceInput
                                        id={`package-${index}-price`}
                                        required
                                        value={row.general_sell_price}
                                        onChange={(e) =>
                                            updateRow(index, {
                                                general_sell_price:
                                                    e.target.value,
                                            })
                                        }
                                        aria-invalid={Boolean(
                                            error('general_sell_price'),
                                        )}
                                    />
                                    {perBase !== null && baseUnit && (
                                        <p className="mt-2 text-xs text-zinc-500 dark:text-zinc-400">
                                            ≈ {formatRupiah(perBase)} per{' '}
                                            {baseUnit.name}
                                            {Number(baseSellPrice) > 0 &&
                                                ` (satuan dasar ${formatRupiah(baseSellPrice)})`}
                                        </p>
                                    )}
                                    <InputError
                                        message={error('general_sell_price')}
                                        className="mt-2"
                                    />
                                </div>
                                <div className="min-w-0">
                                    <Label
                                        htmlFor={`package-${index}-status`}
                                        required
                                    >
                                        Status
                                    </Label>
                                    <Select
                                        id={`package-${index}-status`}
                                        value={row.is_active ? '1' : '0'}
                                        onChange={(e) =>
                                            updateRow(index, {
                                                is_active:
                                                    e.target.value === '1',
                                            })
                                        }
                                    >
                                        <option value="1">Aktif</option>
                                        <option value="0">Tidak Aktif</option>
                                    </Select>
                                    <InputError
                                        message={
                                            error('is_active') ?? error('id')
                                        }
                                        className="mt-2"
                                    />
                                </div>
                            </div>

                            {customerTypes.length > 0 && (
                                <SellPriceFields
                                    customerTypes={customerTypes}
                                    rows={row.prices}
                                    onChange={(prices) =>
                                        updateRow(index, { prices })
                                    }
                                    errors={errors}
                                    errorPrefix={`packages.${index}.prices`}
                                    title={`Harga ${unitName} per Tipe Pembeli`}
                                    generalPrice={row.general_sell_price}
                                />
                            )}
                        </div>
                    );
                })}
            </div>

            <InputError message={errors.packages} className="mt-2" />

            <Button
                type="button"
                outline
                className="mt-4 cursor-pointer"
                disabled={!baseUnitId || rows.length >= MAX_PACKAGES}
                title={baseUnitId ? undefined : 'Pilih satuan dasar dulu'}
                onClick={addRow}
            >
                <PlusIcon />
                Tambah kemasan
            </Button>
        </div>
    );
}
