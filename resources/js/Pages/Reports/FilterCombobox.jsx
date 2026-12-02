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

// Long lists (e.g. ~1,500 product groups) show this many matches at a time.
const MAX_OPTIONS = 100;

/**
 * A select that can be searched by typing, for long option lists.
 * `options` are { id, name }; the first one is usually "Semua ...".
 */
export default function FilterCombobox({
    id,
    label,
    options,
    value,
    onChange,
    placeholder,
    emptyText,
}) {
    const [query, setQuery] = useState('');
    const search = query.trim().toLowerCase();
    const matches = options.filter((option) =>
        option.name.toLowerCase().includes(search),
    );
    const shown = matches.slice(0, MAX_OPTIONS);

    return (
        <div className="min-w-0">
            <label
                htmlFor={id}
                className="block text-sm text-zinc-600 dark:text-zinc-300"
            >
                {label}
            </label>
            <Combobox
                value={value ?? ''}
                onChange={(selected) => onChange(selected ?? '')}
                onClose={() => setQuery('')}
                immediate
            >
                <div className="relative mt-1">
                    <ComboboxInput
                        as={Input}
                        id={id}
                        autoComplete="off"
                        placeholder={placeholder}
                        displayValue={(selected) =>
                            options.find((option) => option.id === selected)
                                ?.name ?? ''
                        }
                        onChange={(event) => setQuery(event.target.value)}
                        onFocus={(event) => event.currentTarget.select()}
                        className="[&_input]:!pr-9"
                    />
                    <ComboboxButton
                        type="button"
                        aria-label={`Tampilkan pilihan ${label.toLowerCase()}`}
                        className="absolute inset-y-0 right-0 flex items-center px-2.5 text-zinc-500 dark:text-zinc-400"
                    >
                        <ChevronDownIcon
                            aria-hidden="true"
                            className="size-4"
                        />
                    </ComboboxButton>
                    <ComboboxOptions className="absolute z-20 mt-1 max-h-60 w-full overflow-y-auto rounded-lg border border-zinc-200 bg-white p-1 shadow-lg empty:invisible dark:border-zinc-700 dark:bg-zinc-800">
                        {shown.length === 0 ? (
                            <div
                                role="presentation"
                                className="px-2 py-1.5 text-sm text-zinc-500 dark:text-zinc-400"
                            >
                                {emptyText}
                            </div>
                        ) : (
                            shown.map((option) => (
                                <ComboboxOption
                                    key={option.id}
                                    value={option.id}
                                    className="cursor-pointer break-words rounded-md px-2 py-1.5 text-sm text-zinc-950 data-[focus]:bg-zinc-100 data-[selected]:font-semibold dark:text-white dark:data-[focus]:bg-zinc-700"
                                >
                                    {option.name}
                                </ComboboxOption>
                            ))
                        )}
                        {matches.length > shown.length && (
                            <div
                                role="presentation"
                                className="px-2 py-1.5 text-xs text-zinc-500 dark:text-zinc-400"
                            >
                                {matches.length - shown.length} lainnya, ketik
                                untuk mencari.
                            </div>
                        )}
                    </ComboboxOptions>
                </div>
            </Combobox>
        </div>
    );
}
