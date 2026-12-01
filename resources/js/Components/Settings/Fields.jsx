import clsx from 'clsx';
import { useEffect, useMemo, useRef } from 'react';
import { PhotoIcon } from '@heroicons/react/24/outline';
import { Button } from '@/Components/Catalyst/button';
import { Subheading } from '@/Components/Catalyst/heading';
import { Text } from '@/Components/Catalyst/text';
import InputError from '@/Components/InputError';

export function SettingRow({ title, required = false, description, children }) {
    return (
        <section className="grid gap-x-8 gap-y-6 sm:grid-cols-2">
            <div className="space-y-1">
                <Subheading>
                    {title}
                    {required && (
                        <span className="font-bold text-red-500"> *</span>
                    )}
                </Subheading>
                <Text>{description}</Text>
            </div>
            <div>{children}</div>
        </section>
    );
}

export function GroupHeader({ title, description }) {
    return (
        <div className="mb-8">
            <h2 className="text-lg/7 font-semibold text-zinc-950 dark:text-white sm:text-base/7">
                {title}
            </h2>
            <Text className="mt-1">{description}</Text>
        </div>
    );
}

export function ImageField({
    label,
    accept,
    previewClassName,
    imageClassName = 'size-full object-contain',
    currentUrl,
    file,
    removed,
    onSelect,
    onRemove,
    error,
}) {
    const inputRef = useRef(null);
    // Preview the picked file without uploading it; free the blob URL after.
    const previewUrl = useMemo(
        () => (file ? URL.createObjectURL(file) : null),
        [file],
    );

    useEffect(
        () => () => {
            if (previewUrl) {
                URL.revokeObjectURL(previewUrl);
            }
        },
        [previewUrl],
    );

    const shownUrl = previewUrl ?? (removed ? null : currentUrl);

    return (
        <div>
            <div className="flex flex-wrap items-center gap-4">
                <div
                    className={clsx(
                        'flex shrink-0 items-center justify-center overflow-hidden rounded-lg ring-1 ring-zinc-950/10 dark:ring-white/10',
                        previewClassName,
                    )}
                >
                    {shownUrl ? (
                        <img
                            src={shownUrl}
                            alt={label}
                            className={imageClassName}
                        />
                    ) : (
                        <PhotoIcon
                            aria-hidden="true"
                            className="size-8 text-zinc-400"
                        />
                    )}
                </div>

                <div className="flex flex-wrap gap-2">
                    <Button
                        type="button"
                        outline
                        className="cursor-pointer"
                        onClick={() => inputRef.current?.click()}
                    >
                        {shownUrl ? 'Ganti' : 'Pilih Gambar'}
                    </Button>
                    {shownUrl && (
                        <Button
                            type="button"
                            plain
                            className="cursor-pointer"
                            onClick={() => {
                                if (inputRef.current) {
                                    inputRef.current.value = '';
                                }

                                onRemove();
                            }}
                        >
                            Hapus
                        </Button>
                    )}
                </div>

                <input
                    ref={inputRef}
                    type="file"
                    accept={accept}
                    className="hidden"
                    aria-label={label}
                    onChange={(e) => onSelect(e.target.files?.[0] ?? null)}
                />
            </div>

            {removed && !file && currentUrl && (
                <p className="mt-2 text-sm text-amber-600 dark:text-amber-400">
                    Gambar akan dihapus saat pengaturan disimpan.
                </p>
            )}
            <InputError message={error} className="mt-2" />
        </div>
    );
}
