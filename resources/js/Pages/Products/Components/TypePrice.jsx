import { formatRupiah } from '@/utils.js';

/**
 * A product's sell price for one non-default customer type. Without a price
 * of its own the cashier charges the general price, shown here as
 * "ikut Umum". Needs product.prices (the product_prices rows) loaded.
 */
export default function TypePrice({ product, customerType }) {
    const price = product.prices?.find(
        (row) => row.customer_type_id === customerType.id,
    );

    if (price) {
        return formatRupiah(price.price);
    }

    return (
        <span className="text-zinc-400 dark:text-zinc-500">
            {formatRupiah(product.general_sell_price)}{' '}
            <span className="text-xs">(ikut Umum)</span>
        </span>
    );
}
