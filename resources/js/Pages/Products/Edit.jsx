import { useForm } from '@inertiajs/react';
import ProductForm from '@/Pages/Products/Components/ProductForm';

export default function ProductEdit({
    product,
    productUnits,
    productTypes,
    productStatuses,
    success,
}) {
    const form = useForm({
        batch_number: product.batch_number,
        pbf_number: product.pbf_number,
        barcode_content: product.barcode_content,
        name: product.name,
        stock: product.stock,
        original_stock: product.stock,
        unit: product.unit,
        type: product.type,
        expire_date: product.expire_date,
        status: product.status,
        purchase_price: product.purchase_price,
        general_sell_price: product.general_sell_price,
        medical_sell_price: product.medical_sell_price,
        supplier_id: product.supplier_id,
        product_group_id: product.product_group_id,
    });

    const submit = (e) => {
        e.preventDefault();

        form.put(route('products.update', product.id), {
            onSuccess: (page) => {
                // Keep the stock baseline and relationships in sync after saving.
                const savedProduct = page.props.product;
                form.setData((prevData) => ({
                    ...prevData,
                    stock: savedProduct.stock,
                    original_stock: savedProduct.stock,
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
            productUnits={productUnits}
            productTypes={productTypes}
            productStatuses={productStatuses}
            success={success}
            form={form}
            onSubmit={submit}
        />
    );
}
