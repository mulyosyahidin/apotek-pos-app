import {
    Combobox,
    ComboboxButton,
    ComboboxInput,
    ComboboxOption,
    ComboboxOptions,
} from '@headlessui/react';
import { ChevronDownIcon } from '@heroicons/react/16/solid';
import { useState } from 'react';
import { Input } from '@/Components/Catalyst/input';

export default function SupplierFilter({ suppliers, value, onChange }) {
    const [query, setQuery] = useState('');
    const options = [
        { id: '', name: 'Semua supplier' },
        { id: 'none', name: 'Tanpa supplier' },
        ...suppliers.map((supplier) => ({
            id: String(supplier.id),
            name: supplier.name,
        })),
    ];
    const search = query.trim().toLowerCase();
    const filteredOptions = options.filter((option) =>
        option.name.toLowerCase().includes(search),
    );

    return (
        <div className="min-w-0">
            <label
                htmlFor="supplier-filter"
                className="block text-sm text-zinc-600 dark:text-zinc-300"
            >
                Supplier
            </label>
            <Combobox
                value={value ?? ''}
                onChange={onChange}
                onClose={() => setQuery('')}
                immediate
            >
                <div className="relative mt-1">
                    <ComboboxInput
                        as={Input}
                        id="supplier-filter"
                        autoComplete="off"
                        placeholder="Ketik nama supplier"
                        displayValue={(id) =>
                            options.find((option) => option.id === id)?.name ??
                            ''
                        }
                        onChange={(event) => setQuery(event.target.value)}
                        onFocus={(event) => event.currentTarget.select()}
                        className="[&_input]:!pr-9"
                    />
                    <ComboboxButton
                        type="button"
                        aria-label="Tampilkan pilihan supplier"
                        className="absolute inset-y-0 right-0 flex items-center px-2.5 text-zinc-500 dark:text-zinc-400"
                    >
                        <ChevronDownIcon
                            aria-hidden="true"
                            className="size-4"
                        />
                    </ComboboxButton>
                    <ComboboxOptions className="absolute z-20 mt-1 max-h-60 w-full overflow-y-auto rounded-lg border border-zinc-200 bg-white p-1 shadow-lg empty:invisible dark:border-zinc-700 dark:bg-zinc-800">
                        {filteredOptions.length === 0 ? (
                            <div
                                role="presentation"
                                className="px-2 py-1.5 text-sm text-zinc-500 dark:text-zinc-400"
                            >
                                Supplier tidak ditemukan
                            </div>
                        ) : (
                            filteredOptions.map((option) => (
                                <ComboboxOption
                                    key={option.id}
                                    value={option.id}
                                    className="cursor-pointer break-words rounded-md px-2 py-1.5 text-sm text-zinc-950 data-[focus]:bg-zinc-100 data-[selected]:font-semibold dark:text-white dark:data-[focus]:bg-zinc-700"
                                >
                                    {option.name}
                                </ComboboxOption>
                            ))
                        )}
                    </ComboboxOptions>
                </div>
            </Combobox>
        </div>
    );
}
