import { useForm } from '@inertiajs/react';
import ProductForm from '@/Pages/Products/Components/ProductForm';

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
