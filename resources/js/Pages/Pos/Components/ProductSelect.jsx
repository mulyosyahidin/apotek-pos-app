import {
    useEffect,
    useState,
    useRef,
    forwardRef,
    useImperativeHandle,
} from 'react';
import { Input } from '@/Components/Catalyst/input.jsx';
import {
    formatDate,
    formatRupiah,
    formatStockBreakdown,
    isExpired,
} from '@/utils.js';

// includeInactive: also list inactive products (goods receipt form, admin only).
// hideStock: leave the stock out of the list (blind count in a stock opname).
// customerTypes: every active customer type; each product then lists the
// price of every type, the default one ("Umum") first (cashier page).
const ProductSelect = forwardRef(
    (
        {
            onChange,
            onClick,
            customerType,
            customerTypes = [],
            includeInactive = false,
            hideStock = false,
        },
        ref,
    ) => {
        const [query, setQuery] = useState('');
        const [options, setOptions] = useState([]);
        const [loading, setLoading] = useState(false);
        const [showDropdown, setShowDropdown] = useState(false);
        const isManualSelect = useRef(false);

        useImperativeHandle(ref, () => ({
            reset() {
                setQuery('');
                onChange('');
            },
            // Pick a product for the user, as if chosen from the list (e.g.
            // a purchase order line received in the goods receipt form).
            select(item) {
                handleSelect(item);
            },
        }));

        useEffect(() => {
            if (isManualSelect.current) {
                isManualSelect.current = false;

                return;
            }

            if (query.length === 0) {
                setOptions([]);
                setShowDropdown(false);

                return;
            }

            const fetchData = async () => {
                setLoading(true);

                try {
                    const response = await fetch(
                        route('api.products.search', {
                            search: query,
                            ...(includeInactive ? { include_inactive: 1 } : {}),
                        }),
                    );
                    const data = await response.json();

                    setOptions(data);
                    setShowDropdown(true);
                } catch (error) {
                    console.error('Error fetching data:', error);
                    setOptions([]);
                }

                setLoading(false);
            };

            const delayDebounce = setTimeout(fetchData, 500);

            return () => clearTimeout(delayDebounce);
        }, [query, includeInactive]);

        // Without the list, only the selected type's price (or the general one).
        const priceTypes =
            customerTypes.length > 0
                ? [
                      ...customerTypes.filter((type) => type.is_default),
                      ...customerTypes.filter((type) => !type.is_default),
                  ]
                : [customerType ?? { id: null, name: 'Umum' }];

        const handleSelect = (item) => {
            isManualSelect.current = true;

            setQuery(item.name);
            onChange(item);
            setShowDropdown(false);
        };

        return (
            <div className="relative">
                <Input
                    type="text"
                    placeholder="Cari Produk..."
                    value={query}
                    onChange={(e) => setQuery(e.target.value)}
                    onClick={onClick}
                    className="w-full"
                />

                {loading && (
                    <div className="absolute right-2 top-2 text-gray-500 dark:text-zinc-400">
                        Loading...
                    </div>
                )}

                {showDropdown && (
                    <ul className="absolute z-50 mt-1 max-h-40 w-full overflow-auto rounded-md border border-gray-300 bg-white shadow-lg dark:border-white/10 dark:bg-zinc-800 dark:text-white">
                        {options.length > 0 ? (
                            options.map((item) => (
                                <li
                                    key={item.id}
                                    className="cursor-pointer p-2 hover:bg-blue-100 dark:hover:bg-white/10"
                                    onClick={() => handleSelect(item)}
                                >
                                    {item.name}
                                    {item.status === 'inactive' && (
                                        <span className="ml-1 font-semibold text-yellow-700 dark:text-yellow-300">
                                            (nonaktif)
                                        </span>
                                    )}{' '}
                                    | Satuan: {item.unit}{' '}
                                    {priceTypes.map((type) => (
                                        <span
                                            key={type.id ?? 'general'}
                                            // The price the cashier charges now stands out.
                                            className={
                                                customerTypes.length > 1 &&
                                                type.id === customerType?.id
                                                    ? 'font-semibold'
                                                    : undefined
                                            }
                                        >
                                            | Harga {type.name}:{' '}
                                            {formatRupiah(
                                                item.sell_prices[type.id] ??
                                                    item.general_sell_price,
                                            )}{' '}
                                        </span>
                                    ))}
                                    {!hideStock &&
                                        `| Stok: ${item.stock} ${item.unit}${
                                            formatStockBreakdown(
                                                item.stock,
                                                item.unit,
                                                item.packages,
                                            )
                                                ? ` (${formatStockBreakdown(item.stock, item.unit, item.packages)})`
                                                : ''
                                        } `}
                                    | Expire:{' '}
                                    {item.expire_date ? (
                                        <span
                                            className={
                                                isExpired(item.expire_date)
                                                    ? 'font-semibold text-red-600 dark:text-red-400'
                                                    : undefined
                                            }
                                        >
                                            {formatDate(item.expire_date)}
                                            {isExpired(item.expire_date) &&
                                                ' (kedaluwarsa)'}
                                        </span>
                                    ) : (
                                        '-'
                                    )}
                                    {item.shelves?.length > 0 &&
                                        ` | Etalase: ${item.shelves.join(', ')}`}
                                    {item.packages?.length > 0 &&
                                        ` | Kemasan: ${item.packages
                                            .map(
                                                (pkg) =>
                                                    `${pkg.unit} (${pkg.factor} ${item.unit}) ${formatRupiah(pkg.sell_prices[customerType?.id] ?? pkg.general_sell_price)}`,
                                            )
                                            .join(', ')}`}
                                </li>
                            ))
                        ) : (
                            <li className="p-2 text-gray-500 dark:text-zinc-400">
                                Tidak ada hasil
                            </li>
                        )}
                    </ul>
                )}
            </div>
        );
    },
);

export default ProductSelect;
