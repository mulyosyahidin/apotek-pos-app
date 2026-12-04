import { useForm } from '@inertiajs/react';
import ProductForm from '@/Pages/Products/Components/ProductForm';
import { useRef } from 'react';

export default function ProductCreate({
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
        batch_number: '',
        pbf_number: '',
        barcode_content: '',
        name: '',
        stock: 0,
        unit_id: '',
        type: '',
        expire_date: '',
        status: 'active',
        purchase_price: 0.0,
        general_sell_price: 0.0,
        // Special prices: [{ customer_type_id, price }]; none = general price.
        prices: [],
        supplier_id: '',
        product_group_id: '',
        drug_category_id: '',
        drug_class_id: '',
        shelf_ids: [],
        // Packages (kemasan): [{ id, unit_id, factor, general_sell_price, is_active, prices }].
        packages: [],
    });

    const supplierSelectRef = useRef(null);
    const productGroupSelectRef = useRef(null);

    const submit = (e) => {
        e.preventDefault();

        form.post(route('products.store'), {
            onSuccess: () => {
                form.reset();

                if (supplierSelectRef.current) {
                    supplierSelectRef.current.reset();
                }

                if (productGroupSelectRef.current) {
                    productGroupSelectRef.current.reset();
                }
            },
        });
    };

    return (
        <ProductForm
            title="Tambah Produk Baru"
            productGroupSelectRef={productGroupSelectRef}
            supplierSelectRef={supplierSelectRef}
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
