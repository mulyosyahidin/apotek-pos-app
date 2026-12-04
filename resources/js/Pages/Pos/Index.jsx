import RequiredMark from '@/Components/RequiredMark';
import { Head, useForm } from '@inertiajs/react';
import AdminLayout from '@/Layouts/AdminLayout';
import { Heading, Subheading } from '@/Components/Catalyst/heading';
import { Divider } from '@/Components/Catalyst/divider';
import { useRef, useState } from 'react';
import { formatDate, formatRupiah, isExpired, printReceipt } from '@/utils.js';
import { ArrowDownTrayIcon, PrinterIcon } from '@heroicons/react/16/solid';
import SaleSuccessDialog from '@/Pages/Pos/Components/SaleSuccessDialog';
import {
    BanknotesIcon,
    PhoneIcon,
    PlusIcon,
    UserIcon,
    UsersIcon,
} from '@heroicons/react/24/outline';
import ProductSelect from '@/Pages/Pos/Components/ProductSelect';
import { Input } from '@/Components/Catalyst/input';
import { Select } from '@/Components/Catalyst/select';
import { Button } from '@/Components/Catalyst/button';
import InputError from '@/Components/InputError';
import SweetAlert2 from 'react-sweetalert2';

export default function PosIndex({
    customerTypes,
    paymentMethods,
    receiptSettings,
    lastSale,
    stockOpnameBlock,
}) {
    const defaultCustomerType =
        customerTypes.find((type) => type.is_default) ?? customerTypes[0];
    const defaultPaymentMethod =
        paymentMethods.find((method) => method.is_default) ?? paymentMethods[0];

    const { data, setData, post, processing, errors, reset, transform } =
        useForm({
            name: '',
            phone_number: '',
            payment_type: 'paid-off',
            payment_method_id: defaultPaymentMethod?.id ?? '',
            customer_type_id: defaultCustomerType?.id ?? '',
            items: [],
        });

    const [swalProps, setSwalProps] = useState({});

    // react-sweetalert2 only opens when `show` changes, so reset it on close;
    // otherwise a second popup on the same page would never appear.
    const showAlert = (props) => {
        setSwalProps({
            ...props,
            // Follow the app's light/dark mode (the class on <html>).
            theme: document.documentElement.classList.contains('dark')
                ? 'dark'
                : 'light',
            show: true,
            onResolve: () => setSwalProps({ show: false }),
        });
    };

    // The sale shown in the "Transaksi Berhasil" dialog, null when closed.
    const [saleDialog, setSaleDialog] = useState(null);
    const [printing, setPrinting] = useState(false);

    const printSale = async (transactionId) => {
        setPrinting(true);

        try {
            await printReceipt(transactionId);
        } catch {
            showAlert({
                title: 'Nota gagal dicetak',
                text: 'Nota tidak dapat dimuat. Muat ulang halaman lalu coba lagi.',
                icon: 'error',
            });
        } finally {
            setPrinting(false);
        }
    };

    // An attachment response: the browser downloads it and stays on the page.
    const downloadSale = (transactionId) =>
        window.location.assign(route('receipts.download', transactionId));

    const productSelectRef = useRef(null);

    const [items, setItems] = useState([]);
    const [tempProduct, setTempProduct] = useState(null);
    const [tempQuantity, setTempQuantity] = useState(1);
    // The package to sell the selected product in; '' = its base unit.
    const [tempPackageId, setTempPackageId] = useState('');
    const [tempMaxStock, setTempMaxStock] = useState(0);
    const [checkingStock, setCheckingStock] = useState(false);

    const [pay, setPay] = useState(0);

    // Derived from the form on every render, so the total, item prices and
    // change always match the customer type that is sent to the server.
    const customerType = customerTypes.find(
        (type) => type.id === Number(data.customer_type_id),
    );
    // sell_prices comes from the server with the fallback to the general
    // price already applied; the general price covers a type activated after
    // the product was added to the cart.
    const priceOf = (item) =>
        Number(item.sell_prices[data.customer_type_id] ?? item.general_price);
    const subtotalOf = (item) => item.quantity * priceOf(item);
    const total = items.reduce((sum, item) => sum + subtotalOf(item), 0);
    const paymentMethod = paymentMethods.find(
        (method) => method.id === Number(data.payment_method_id),
    );
    // QRIS, transfer and cards are always paid exactly: only cash has change.
    const givesChange = paymentMethod?.gives_change ?? true;
    const paidAmount = givesChange ? Number(pay || 0) : total;
    // Negative when the payment is short, so the cashier sees how much is missing.
    const cashback = paidAmount - total;
    // The sale is always recorded as paid off, so the payment must cover the total.
    const isPayShort = items.length > 0 && cashback < 0;
    const expiredItems = items.filter((item) => isExpired(item.expire_date));

    const handleChange = (e) => {
        const { name, value } = e.target;

        setData((prevData) => ({
            ...prevData,
            [name]: value,
        }));
    };

    // Ask the server for the live stock, for the total quantity of this product
    // in the cart (already in the cart + the new quantity).
    const checkAvailability = async (product, quantity) => {
        const response = await fetch(
            route('api.products.availability', {
                product: product.id,
                quantity,
            }),
            { headers: { Accept: 'application/json' } },
        );

        if (response.status === 404) {
            return {
                available: false,
                reason: 'deleted',
                message: `Produk ${product.name} sudah dihapus dan tidak bisa dijual.`,
            };
        }

        if (!response.ok) {
            throw new Error(`HTTP ${response.status}`);
        }

        return response.json();
    };

    const handleAddItem = async () => {
        if (!tempProduct || Number(tempQuantity) <= 0 || checkingStock) {
            return;
        }

        const tempPackage =
            tempProduct.packages?.find(
                (pkg) => pkg.id === Number(tempPackageId),
            ) ?? null;
        const factor = tempPackage?.factor ?? 1;
        // Stock is counted in the base unit, over every line of this product.
        const inCart = items
            .filter((item) => item.id === tempProduct.id)
            .reduce((sum, item) => sum + item.quantity * item.factor, 0);

        let availability;
        setCheckingStock(true);

        try {
            availability = await checkAvailability(
                tempProduct,
                inCart + Number(tempQuantity) * factor,
            );
        } catch (error) {
            console.error('Error checking stock:', error);
            showAlert({
                title: 'Gagal memeriksa stok',
                text: 'Stok tidak dapat diperiksa ke server. Periksa koneksi lalu coba lagi.',
                icon: 'error',
            });

            return;
        } finally {
            setCheckingStock(false);
        }

        if (!availability.available) {
            const isStockShort = availability.reason === 'insufficient_stock';

            showAlert({
                title: isStockShort
                    ? 'Stok tidak mencukupi'
                    : 'Produk tidak bisa dijual',
                text:
                    isStockShort && inCart > 0
                        ? `${availability.message} Di keranjang sudah ${inCart} ${tempProduct.unit}.`
                        : availability.message,
                icon: 'error',
            });

            return;
        }

        // One line per product and unit.
        const existingIndex = items.findIndex(
            (item) =>
                item.id === tempProduct.id &&
                item.product_unit_id === (tempPackage?.id ?? null),
        );

        let updatedItems;

        if (existingIndex !== -1) {
            updatedItems = items.map((item, index) =>
                index === existingIndex
                    ? {
                          ...item,
                          quantity:
                              Number(item.quantity) + Number(tempQuantity),
                      }
                    : item,
            );
        } else {
            const newItem = {
                id: tempProduct.id,
                // null = sold in the base unit.
                product_unit_id: tempPackage?.id ?? null,
                unit: tempPackage?.unit ?? tempProduct.unit,
                factor,
                base_unit: tempProduct.unit,
                product: tempProduct.name,
                expire_date: tempProduct.expire_date,
                quantity: Number(tempQuantity),
                // Prices per customer type, so switching the type re-prices the cart.
                general_price: Number(
                    (tempPackage ?? tempProduct).general_sell_price,
                ),
                sell_prices: (tempPackage ?? tempProduct).sell_prices,
            };

            updatedItems = [...items, newItem];
        }

        setItems(updatedItems);
        setData((prevData) => ({ ...prevData, items: updatedItems }));

        if (productSelectRef.current) {
            productSelectRef.current.reset();
        }

        setTempQuantity(1);
        setTempPackageId('');
    };

    const handleRemoveItem = (index) => {
        const updatedItems = items.filter((_, i) => i !== index);

        setItems(updatedItems);
        setData((prevData) => ({ ...prevData, items: updatedItems }));
    };

    // The field shows "Rp 50.000"; keep only the digits as the numeric value.
    const handlePayChange = (e) => {
        const digits = e.target.value.replace(/\D/g, '');

        setPay(digits === '' ? '' : Number(digits));
    };

    const submit = (e) => {
        e.preventDefault();

        // The money handed over, stored for the receipt (method / Kembali).
        // Without change the payment is the total; the server enforces it too.
        transform((values) => ({
            ...values,
            paid_amount: givesChange
                ? pay === ''
                    ? null
                    : Number(pay)
                : total,
        }));

        post(route('cashier.store'), {
            onSuccess: (page) => {
                reset();

                setItems([]);
                setTempProduct(null);
                setTempQuantity(1);
                setTempPackageId('');
                setPay(0);

                if (productSelectRef.current) {
                    productSelectRef.current.reset();
                }

                // After the redirect, lastSale is the sale just saved.
                const savedSale = page.props.lastSale;

                if (receiptSettings.show_print_dialog && savedSale) {
                    setSaleDialog(savedSale);
                } else {
                    showAlert({
                        title: 'Berhasil!',
                        text: savedSale
                            ? `Transaksi ${savedSale.invoice_number} tersimpan.`
                            : 'Berhasil menambah transaksi',
                        icon: 'success',
                    });
                }
            },
            onError: (errors) => {
                // Keep the cart and form so the cashier can adjust and retry.
                showAlert({
                    title: 'Transaksi gagal',
                    text:
                        Object.values(errors)[0] ??
                        'Transaksi tidak dapat disimpan.',
                    icon: 'error',
                });
            },
        });
    };

    return (
        <>
            <Head title="Kasir" />

            <AdminLayout>
                {stockOpnameBlock && (
                    <div
                        className={`mb-6 border-l-4 p-4 text-sm ${stockOpnameBlock.mode === 'all' ? 'border-red-500 bg-red-50 text-red-800 dark:bg-red-950/40 dark:text-red-200' : 'border-yellow-400 bg-yellow-50 text-yellow-800 dark:bg-yellow-950/40 dark:text-yellow-200'}`}
                        role="alert"
                    >
                        <p className="font-semibold">
                            Stok opname {stockOpnameBlock.number} sedang
                            berjalan.
                        </p>
                        <p className="mt-1">
                            {stockOpnameBlock.mode === 'all'
                                ? 'Semua penjualan dihentikan sementara sampai admin menyelesaikan atau membatalkan stok opname.'
                                : 'Produk yang sedang dihitung belum bisa dijual sampai stok opname selesai. Produk lain tetap bisa dijual.'}
                        </p>
                    </div>
                )}

                <div className="flex flex-wrap items-center justify-between gap-4">
                    <Heading>KASIR</Heading>

                    {lastSale && (
                        <div className="flex flex-wrap items-center gap-2 text-sm">
                            <span className="text-zinc-500 dark:text-zinc-400">
                                Nota terakhir:{' '}
                                <span className="font-medium text-zinc-950 dark:text-white">
                                    {lastSale.invoice_number}
                                </span>{' '}
                                · {formatRupiah(lastSale.total)}
                            </span>
                            <Button
                                outline
                                className="cursor-pointer"
                                disabled={printing}
                                onClick={() => printSale(lastSale.id)}
                            >
                                <PrinterIcon />
                                Cetak
                            </Button>
                            <Button
                                plain
                                className="cursor-pointer"
                                onClick={() => downloadSale(lastSale.id)}
                            >
                                <ArrowDownTrayIcon />
                                Unduh
                            </Button>
                        </div>
                    )}
                </div>

                <Divider className="my-10" soft />

                <form method="post" onSubmit={submit}>
                    <section className="grid gap-x-8 sm:grid-cols-2">
                        <div></div>
                        <div>
                            <div className="mb-3 flex">
                                <span className="inline-flex items-center rounded-l-md border border-r-0 border-gray-300 bg-gray-200 px-3 text-sm text-gray-900 dark:border-white/10 dark:bg-white/10 dark:text-white">
                                    Item
                                </span>
                                <input
                                    type="text"
                                    className="flex-1 rounded-r-md border border-gray-300 bg-white p-2 text-sm text-gray-900 focus:border-blue-500 focus:ring-blue-500 dark:border-white/10 dark:bg-white/5 dark:text-white"
                                    aria-label="Sizing example input"
                                    aria-describedby="inputGroup-sizing-default"
                                    value={items.length}
                                    disabled={true}
                                />
                            </div>
                        </div>
                    </section>

                    <section className="mb-5 grid gap-x-8 sm:grid-cols-2">
                        <div></div>
                        <div>
                            <div className="mb-3 flex">
                                <span className="inline-flex items-center rounded-l-md border border-r-0 border-gray-300 bg-gray-200 px-3 text-sm text-gray-900 dark:border-white/10 dark:bg-white/10 dark:text-white">
                                    Total
                                </span>
                                <input
                                    type="text"
                                    className="flex-1 rounded-r-md border border-gray-300 bg-white p-2 text-sm text-gray-900 focus:border-blue-500 focus:ring-blue-500 dark:border-white/10 dark:bg-white/5 dark:text-white"
                                    aria-label="Sizing example input"
                                    aria-describedby="inputGroup-sizing-default"
                                    value={formatRupiah(total)}
                                    disabled={true}
                                />
                            </div>
                        </div>
                    </section>

                    <div className="mb-5 grid gap-x-8 rounded bg-gray-50 p-5 dark:bg-white/[2.5%] dark:ring-1 dark:ring-white/10 sm:grid-cols-2">
                        <div className="space-y-5">
                            <div>
                                <label
                                    htmlFor="name"
                                    className="block text-sm font-medium leading-6 text-gray-900 dark:text-white"
                                >
                                    Nama
                                    <RequiredMark />
                                </label>
                                <div className="relative mt-2 rounded-md shadow-sm">
                                    <div className="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3">
                                        <UserIcon
                                            aria-hidden="true"
                                            className="h-5 w-5 text-gray-400 dark:text-zinc-500"
                                        />
                                    </div>
                                    <input
                                        id="name"
                                        name="name"
                                        type="text"
                                        onChange={handleChange}
                                        value={data.name}
                                        className="block w-full rounded-md border-0 bg-white py-1.5 pl-10 text-gray-900 ring-1 ring-inset ring-gray-300 placeholder:text-gray-400 focus:ring-2 focus:ring-inset focus:ring-indigo-600 dark:bg-white/5 dark:text-white dark:ring-white/10 dark:placeholder:text-zinc-500 sm:text-sm sm:leading-6"
                                    />
                                </div>

                                <InputError
                                    message={errors.name}
                                    className="mt-2"
                                />
                            </div>

                            <div>
                                <label
                                    htmlFor="phone-number"
                                    className="block text-sm font-medium leading-6 text-gray-900 dark:text-white"
                                >
                                    No. HP
                                </label>
                                <div className="relative mt-2 rounded-md shadow-sm">
                                    <div className="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3">
                                        <PhoneIcon
                                            aria-hidden="true"
                                            className="h-5 w-5 text-gray-400 dark:text-zinc-500"
                                        />
                                    </div>
                                    <input
                                        id="phone-number"
                                        name="phone_number"
                                        type="text"
                                        onChange={handleChange}
                                        value={data.phone_number}
                                        className="block w-full rounded-md border-0 bg-white py-1.5 pl-10 text-gray-900 ring-1 ring-inset ring-gray-300 placeholder:text-gray-400 focus:ring-2 focus:ring-inset focus:ring-indigo-600 dark:bg-white/5 dark:text-white dark:ring-white/10 dark:placeholder:text-zinc-500 sm:text-sm sm:leading-6"
                                    />
                                </div>

                                <InputError
                                    message={errors.phone_number}
                                    className="mt-2"
                                />
                            </div>
                        </div>
                        <div className="space-y-5">
                            <div>
                                <label
                                    htmlFor="payment-method"
                                    className="block text-sm font-medium leading-6 text-gray-900 dark:text-white"
                                >
                                    Metode Pembayaran
                                </label>
                                <div className="relative mt-2 rounded-md shadow-sm">
                                    <div className="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3">
                                        <BanknotesIcon
                                            aria-hidden="true"
                                            className="h-5 w-5 text-gray-400 dark:text-zinc-500"
                                        />
                                    </div>
                                    <select
                                        id="payment-method"
                                        name="payment_method_id"
                                        value={data.payment_method_id}
                                        onChange={handleChange}
                                        className="block w-full rounded-md border-0 bg-white py-1.5 pl-10 text-gray-900 ring-1 ring-inset ring-gray-300 placeholder:text-gray-400 focus:ring-2 focus:ring-inset focus:ring-indigo-600 dark:bg-white/5 dark:text-white dark:ring-white/10 dark:*:bg-zinc-800 dark:*:text-white sm:text-sm sm:leading-6"
                                    >
                                        {paymentMethods.map((method) => (
                                            <option
                                                key={method.id}
                                                value={method.id}
                                            >
                                                {method.name}
                                            </option>
                                        ))}
                                    </select>
                                    <InputError
                                        message={errors.payment_method_id}
                                        className="mt-2"
                                    />
                                </div>
                            </div>

                            <div>
                                <label
                                    htmlFor="customer-type"
                                    className="block text-sm font-medium leading-6 text-gray-900 dark:text-white"
                                >
                                    Tipe Pembeli
                                    <RequiredMark />
                                </label>
                                <div className="relative mt-2 rounded-md shadow-sm">
                                    <div className="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3">
                                        <UsersIcon
                                            aria-hidden="true"
                                            className="h-5 w-5 text-gray-400 dark:text-zinc-500"
                                        />
                                    </div>
                                    <select
                                        id="customer-type"
                                        name="customer_type_id"
                                        value={data.customer_type_id}
                                        onChange={handleChange}
                                        className="block w-full rounded-md border-0 bg-white py-1.5 pl-10 text-gray-900 ring-1 ring-inset ring-gray-300 placeholder:text-gray-400 focus:ring-2 focus:ring-inset focus:ring-indigo-600 dark:bg-white/5 dark:text-white dark:ring-white/10 dark:*:bg-zinc-800 dark:*:text-white sm:text-sm sm:leading-6"
                                    >
                                        {customerTypes.map((type) => (
                                            <option
                                                key={type.id}
                                                value={type.id}
                                            >
                                                {type.name}
                                            </option>
                                        ))}
                                    </select>
                                    <InputError
                                        message={errors.customer_type_id}
                                        className="mt-2"
                                    />
                                </div>
                            </div>
                        </div>
                    </div>

                    <section className="mb-5 grid gap-x-8 gap-y-5 sm:grid-cols-2">
                        <div>
                            <Subheading className="mb-2">
                                Produk
                                <RequiredMark />
                            </Subheading>
                            <ProductSelect
                                ref={productSelectRef}
                                customerType={customerType}
                                customerTypes={customerTypes}
                                onChange={(product) => {
                                    setTempProduct(product);
                                    setTempPackageId('');
                                    setTempMaxStock(product.stock);
                                }}
                                onClick={() => {
                                    setTempMaxStock(0);
                                }}
                            />
                        </div>

                        <div className="grid grid-cols-[minmax(0,1fr)_minmax(0,1fr)_theme(spacing.11)] gap-x-3 gap-y-5 xl:grid-cols-5">
                            <div className="min-w-0 xl:col-span-2">
                                <Subheading className="mb-2">
                                    Jumlah
                                    <RequiredMark />
                                    {tempMaxStock > 0 && (
                                        <small className="ml-3 text-gray-500 dark:text-zinc-400">
                                            (Stok saat ini: {tempMaxStock}{' '}
                                            {tempProduct?.unit})
                                        </small>
                                    )}
                                </Subheading>
                                <Input
                                    type="number"
                                    value={tempQuantity}
                                    onChange={(e) =>
                                        setTempQuantity(e.target.value)
                                    }
                                />
                            </div>

                            <div className="min-w-0 xl:col-span-2">
                                <Subheading className="mb-2">Satuan</Subheading>
                                <Select
                                    aria-label="Satuan"
                                    value={tempPackageId}
                                    disabled={!tempProduct?.packages?.length}
                                    onChange={(e) =>
                                        setTempPackageId(e.target.value)
                                    }
                                >
                                    <option value="">
                                        {tempProduct?.unit ?? '—'}
                                    </option>
                                    {tempProduct?.packages?.map((pkg) => (
                                        <option key={pkg.id} value={pkg.id}>
                                            {pkg.unit} (isi {pkg.factor}{' '}
                                            {tempProduct.unit})
                                        </option>
                                    ))}
                                </Select>
                            </div>

                            <div className="flex items-end xl:col-span-1">
                                <Button
                                    aria-label="Tambah produk"
                                    className="flex h-10 w-11 shrink-0 cursor-pointer items-center justify-center px-0 xl:w-full xl:px-3"
                                    onClick={handleAddItem}
                                    disabled={checkingStock}
                                >
                                    <PlusIcon
                                        aria-hidden="true"
                                        className="size-5 xl:hidden"
                                    />
                                    <span className="hidden xl:inline">
                                        Tambah
                                    </span>
                                </Button>
                            </div>
                        </div>
                    </section>

                    {expiredItems.length > 0 && (
                        <div
                            className="mt-8 border-l-4 border-yellow-400 bg-yellow-50 p-4 text-sm text-yellow-800 dark:bg-yellow-950/40 dark:text-yellow-200"
                            role="alert"
                        >
                            <p className="font-semibold">
                                Ada {expiredItems.length} item yang sudah
                                melewati tanggal kedaluwarsa di sistem.
                            </p>
                            <p className="mt-1">
                                Periksa tanggal kedaluwarsa pada kemasan sebelum
                                menjual. Jika produk masih layak dan tanggal di
                                sistem belum diperbarui, minta admin memperbarui
                                tanggal kedaluwarsanya.
                            </p>
                        </div>
                    )}

                    <div className="mb-8 mt-8 flow-root">
                        <div className="-mx-4 -my-2 overflow-x-auto sm:-mx-6 lg:-mx-8">
                            <div className="inline-block min-w-full py-2 align-middle sm:px-6 lg:px-8">
                                <div className="overflow-hidden shadow ring-1 ring-black ring-opacity-5 dark:ring-white/10 sm:rounded-lg">
                                    <table className="min-w-full divide-y divide-gray-300 dark:divide-white/10">
                                        <thead className="bg-gray-50 dark:bg-white/[2.5%]">
                                            <tr>
                                                <th
                                                    scope="col"
                                                    className="py-3.5 pl-4 pr-3 text-left text-sm font-semibold text-gray-900 dark:text-white sm:pl-6"
                                                >
                                                    Produk
                                                </th>
                                                <th
                                                    scope="col"
                                                    className="px-3 py-3.5 text-center text-sm font-semibold text-gray-900 dark:text-white"
                                                >
                                                    Jumlah
                                                </th>
                                                <th
                                                    scope="col"
                                                    className="px-3 py-3.5 text-left text-sm font-semibold text-gray-900 dark:text-white"
                                                >
                                                    Harga Jual
                                                </th>
                                                <th
                                                    scope="col"
                                                    className="px-3 py-3.5 text-left text-sm font-semibold text-gray-900 dark:text-white"
                                                >
                                                    Sub Total
                                                </th>
                                                <th
                                                    scope="col"
                                                    className="relative py-3.5 pl-3 pr-4 sm:pr-6"
                                                >
                                                    <span className="sr-only">
                                                        Hapus
                                                    </span>
                                                </th>
                                            </tr>
                                        </thead>
                                        <tbody className="divide-y divide-gray-200 bg-white dark:divide-white/10 dark:bg-zinc-900">
                                            {items.length === 0 ? (
                                                <tr>
                                                    <td
                                                        colSpan="5"
                                                        className="py-4 text-center text-sm text-gray-500 dark:text-zinc-400"
                                                    >
                                                        Tidak ada item dalam
                                                        keranjang
                                                    </td>
                                                </tr>
                                            ) : (
                                                items.map((item, index) => (
                                                    <tr key={index}>
                                                        <td className="whitespace-nowrap py-4 pl-4 pr-3 text-sm font-medium text-gray-900 dark:text-white sm:pl-6">
                                                            {item.product}
                                                            {isExpired(
                                                                item.expire_date,
                                                            ) && (
                                                                <span className="ml-2 inline-flex items-center rounded-md bg-red-50 px-1.5 py-0.5 text-xs font-medium text-red-700 ring-1 ring-inset ring-red-600/20 dark:bg-red-500/10 dark:text-red-300 dark:ring-red-500/30">
                                                                    Kedaluwarsa{' '}
                                                                    {formatDate(
                                                                        item.expire_date,
                                                                    )}
                                                                </span>
                                                            )}
                                                        </td>
                                                        <td className="whitespace-nowrap px-3 py-4 text-center text-sm text-gray-500 dark:text-zinc-400">
                                                            {item.quantity}{' '}
                                                            {item.unit}
                                                            {item.factor >
                                                                1 && (
                                                                <span className="block text-xs">
                                                                    ={' '}
                                                                    {item.quantity *
                                                                        item.factor}{' '}
                                                                    {
                                                                        item.base_unit
                                                                    }
                                                                </span>
                                                            )}
                                                        </td>
                                                        <td className="whitespace-nowrap px-3 py-4 text-sm text-gray-500 dark:text-zinc-400">
                                                            {formatRupiah(
                                                                priceOf(item),
                                                            )}
                                                        </td>
                                                        <td className="whitespace-nowrap px-3 py-4 text-sm text-gray-500 dark:text-zinc-400">
                                                            {formatRupiah(
                                                                subtotalOf(
                                                                    item,
                                                                ),
                                                            )}
                                                        </td>
                                                        <td className="relative whitespace-nowrap py-4 pl-3 pr-4 text-right text-sm font-medium sm:pr-6">
                                                            <button
                                                                onClick={() =>
                                                                    handleRemoveItem(
                                                                        index,
                                                                    )
                                                                }
                                                                className="text-indigo-600 hover:text-indigo-900 dark:text-indigo-400 dark:hover:text-indigo-300"
                                                            >
                                                                Hapus
                                                            </button>
                                                        </td>
                                                    </tr>
                                                ))
                                            )}
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>

                    <section className="grid gap-x-8 gap-y-6 sm:grid-cols-2">
                        <div className="flex items-stretch gap-2">
                            <div className="relative flex-1">
                                <label
                                    htmlFor="pay"
                                    className="absolute -top-2 left-2 inline-block bg-white px-1 text-xs font-medium text-gray-900 dark:bg-zinc-900 dark:text-white"
                                >
                                    Bayar
                                    {givesChange && <RequiredMark />}
                                </label>
                                <input
                                    id="pay"
                                    name="pay"
                                    type="text"
                                    inputMode="numeric"
                                    value={
                                        !givesChange
                                            ? `Rp ${total.toLocaleString('id-ID')}`
                                            : pay === ''
                                              ? ''
                                              : `Rp ${pay.toLocaleString('id-ID')}`
                                    }
                                    onChange={handlePayChange}
                                    disabled={total === 0 || !givesChange}
                                    className="block w-full rounded-md border-0 bg-white px-3 py-2.5 text-gray-900 shadow-sm ring-1 ring-inset ring-gray-300 placeholder:text-gray-400 focus:ring-2 focus:ring-inset focus:ring-indigo-600 dark:bg-white/5 dark:text-white dark:ring-white/10 dark:placeholder:text-zinc-500 sm:text-sm sm:leading-6"
                                />
                            </div>
                            <Button
                                outline
                                className="shrink-0 cursor-pointer"
                                disabled={total === 0 || !givesChange}
                                onClick={() => setPay(total)}
                            >
                                Uang pas
                            </Button>
                        </div>

                        <div className="relative">
                            <label
                                htmlFor="cashback"
                                className="absolute -top-2 left-2 inline-block bg-white px-1 text-xs font-medium text-gray-900 dark:bg-zinc-900 dark:text-white"
                            >
                                Kembali
                            </label>
                            <input
                                id="cashback"
                                type="text"
                                value={formatRupiah(cashback)}
                                disabled={true}
                                className={`block w-full rounded-md border-0 bg-white px-3 py-2.5 shadow-sm ring-1 ring-inset ring-gray-300 placeholder:text-gray-400 focus:ring-2 focus:ring-inset focus:ring-indigo-600 dark:bg-white/[2.5%] dark:ring-white/10 dark:placeholder:text-zinc-500 sm:text-sm sm:leading-6 ${
                                    cashback < 0
                                        ? 'text-red-600 dark:text-red-400'
                                        : 'text-gray-900 dark:text-white'
                                }`}
                            />
                        </div>
                    </section>

                    <div className="mt-5">
                        {isPayShort && (
                            <p className="mb-3 text-sm text-red-600 dark:text-red-400">
                                Uang bayar kurang {formatRupiah(-cashback)}. Isi
                                kolom Bayar atau tekan "Uang pas" untuk
                                menyimpan.
                            </p>
                        )}
                        {processing ||
                        items.length === 0 ||
                        data.name === '' ||
                        isPayShort ? (
                            <Button
                                type="submit"
                                className={'mt-5 w-full cursor-not-allowed'}
                                disabled
                            >
                                Simpan
                            </Button>
                        ) : (
                            <Button
                                type="submit"
                                className={'mt-5 w-full cursor-pointer'}
                            >
                                Simpan
                            </Button>
                        )}
                    </div>
                </form>
            </AdminLayout>

            <SweetAlert2 {...swalProps} />

            <SaleSuccessDialog
                sale={saleDialog}
                open={saleDialog !== null}
                onClose={() => setSaleDialog(null)}
                onPrint={() => printSale(saleDialog.id)}
                onDownload={() => downloadSale(saleDialog.id)}
                printing={printing}
            />
        </>
    );
}
