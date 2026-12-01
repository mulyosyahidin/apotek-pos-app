import { useForm } from '@inertiajs/react';

/**
 * A settings form that uploads images. For each image key the form holds
 * `<key>` (the picked file) and `remove_<key>` (a flag to delete it).
 */
export default function useImageForm({
    fields,
    imageKeys,
    settings,
    routeName,
}) {
    const form = useForm({
        ...fields,
        ...Object.fromEntries(
            imageKeys.flatMap((key) => [
                [key, null],
                [`remove_${key}`, false],
            ]),
        ),
    });
    const { data, setData, post, errors, transform } = form;

    // Send an image only when one was picked, so an empty field is not
    // mistaken for an upload.
    transform((values) => {
        const sent = { ...values };

        imageKeys.forEach((key) => {
            if (!sent[key]) {
                delete sent[key];
            }
        });

        return sent;
    });

    const imageProps = (key) => ({
        currentUrl: settings[`${key}_url`],
        file: data[key],
        removed: data[`remove_${key}`],
        error: errors[key],
        onSelect: (file) =>
            setData((prev) => ({
                ...prev,
                [key]: file,
                [`remove_${key}`]: false,
            })),
        onRemove: () =>
            setData((prev) => ({
                ...prev,
                [key]: null,
                [`remove_${key}`]: true,
            })),
    });

    const submit = (e) => {
        e.preventDefault();

        post(route(routeName), {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () =>
                setData((prev) => {
                    const next = { ...prev };

                    imageKeys.forEach((key) => {
                        next[key] = null;
                        next[`remove_${key}`] = false;
                    });

                    return next;
                }),
        });
    };

    return { ...form, imageProps, submit };
}
