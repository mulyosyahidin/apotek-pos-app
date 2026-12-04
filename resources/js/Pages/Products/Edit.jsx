import { useForm } from '@inertiajs/react';
import ProductForm from '@/Pages/Products/Components/ProductForm';

// The form rows of the product's packages, with only the active types'
// prices (as for the product's own prices).
const packageRows = (product, customerTypes) =>
    product.packages.map((pkg) => ({
        id: pkg.id,
        unit_id: pkg.unit_id,
        factor: pkg.factor,
        general_sell_price: pkg.general_sell_price,
        is_active: pkg.is_active,
        prices: pkg.prices
            .filter((price) =>
                customerTypes.some(
                    (type) => type.id === price.customer_type_id,
                ),
            )
            .map(({ customer_type_id, price }) => ({
                customer_type_id,
                price,
            })),
    }));

export default function ProductEdit({
    product,
    units,
    shelves,
    productTypes,
    productStatuses,
    customerTypes,
    drugClasses,
    drugCategories,
    success,
}) {
    const form = useForm({
        batch_number: product.batch_number,
        pbf_number: product.pbf_number,
        barcode_content: product.barcode_content,
        name: product.name,
        stock: product.stock,
        unit_id: product.unit_id,
        type: product.type,
        expire_date: product.expire_date,
        status: product.status,
        purchase_price: product.purchase_price,
        general_sell_price: product.general_sell_price,
        // Special prices of the active types: [{ customer_type_id, price }].
        prices: product.prices
            .filter((price) =>
                customerTypes.some(
                    (type) => type.id === price.customer_type_id,
                ),
            )
            .map(({ customer_type_id, price }) => ({
                customer_type_id,
                price,
            })),
        supplier_id: product.supplier_id,
        product_group_id: product.product_group_id,
        drug_category_id: product.drug_category_id ?? '',
        drug_class_id: product.drug_class_id ?? '',
        shelf_ids: product.shelves.map((shelf) => shelf.id),
        packages: packageRows(product, customerTypes),
    });

    const submit = (e) => {
        e.preventDefault();

        form.put(route('products.update', product.id), {
            onSuccess: (page) => {
                // Keep the stock display and relationships in sync after saving.
                const savedProduct = page.props.product;
                form.setData((prevData) => ({
                    ...prevData,
                    stock: savedProduct.stock,
                    supplier_id: savedProduct.supplier_id,
                    product_group_id: savedProduct.product_group_id,
                    // New packages now have an id; without it the next save
                    // would add them again.
                    packages: packageRows(savedProduct, customerTypes),
                }));
            },
        });
    };

    return (
        <ProductForm
            title="Edit Produk"
            product={product}
            units={units}
            shelves={shelves}
            productTypes={productTypes}
            productStatuses={productStatuses}
            customerTypes={customerTypes}
            drugClasses={drugClasses}
            drugCategories={drugCategories}
            success={success}
            form={form}
            onSubmit={submit}
        />
    );
}
