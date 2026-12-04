import RequiredMark from '@/Components/RequiredMark';
import { Deferred, Head, useForm } from '@inertiajs/react';
import { Button } from '@/Components/Catalyst/button';
import {
    Description,
    ErrorMessage,
    Field,
    FieldGroup,
    Fieldset,
    Label,
} from '@/Components/Catalyst/fieldset';
import { Subheading } from '@/Components/Catalyst/heading';
import { Input } from '@/Components/Catalyst/input';
import SettingsShell from '@/Components/Settings/SettingsShell';

const sourceLabel = (source) => {
    switch (source) {
        case 'app':
            return 'diatur di aplikasi';
        case 'env':
            return 'dari file .env';
        default:
            return 'belum diatur';
    }
};

const chatTypeLabel = (type) => {
    switch (type) {
        case 'channel':
            return 'Channel';
        case 'supergroup':
        case 'group':
            return 'Grup';
        case 'private':
            return 'Chat pribadi';
        default:
            return type ?? '-';
    }
};

function BotInfo({ botInfo }) {
    if (!botInfo.configured) {
        return (
            <p className="text-sm text-zinc-500 dark:text-zinc-400">
                Token bot belum diatur. Isi pengaturan di bawah.
            </p>
        );
    }

    return (
        <dl className="grid gap-4 text-sm sm:grid-cols-2">
            <div>
                <dt className="text-zinc-500 dark:text-zinc-400">Bot</dt>
                <dd className="mt-1 font-medium text-zinc-900 dark:text-white">
                    {botInfo.bot ? (
                        <>
                            {botInfo.bot.name}
                            {botInfo.bot.username && (
                                <>
                                    {' '}
                                    <a
                                        href={`https://t.me/${botInfo.bot.username}`}
                                        target="_blank"
                                        rel="noreferrer"
                                        className="text-indigo-600 hover:underline dark:text-indigo-400"
                                    >
                                        @{botInfo.bot.username}
                                    </a>
                                </>
                            )}
                        </>
                    ) : (
                        <span className="text-red-600 dark:text-red-400">
                            Tidak dapat dihubungi: {botInfo.bot_error}
                        </span>
                    )}
                </dd>
            </div>
            <div>
                <dt className="text-zinc-500 dark:text-zinc-400">
                    Tujuan backup
                </dt>
                <dd className="mt-1 font-medium text-zinc-900 dark:text-white">
                    {botInfo.chat ? (
                        <>
                            {botInfo.chat.title}{' '}
                            <span className="font-normal text-zinc-500 dark:text-zinc-400">
                                ({chatTypeLabel(botInfo.chat.type)})
                            </span>
                        </>
                    ) : botInfo.chat_error ? (
                        <span className="text-red-600 dark:text-red-400">
                            Tidak dapat diakses: {botInfo.chat_error}
                        </span>
                    ) : (
                        '-'
                    )}
                </dd>
            </div>
        </dl>
    );
}

export default function TelegramSettings({
    settings,
    botInfo,
    success,
    error,
}) {
    const { data, setData, put, processing, errors } = useForm({
        bot_token: '',
        chat_id: settings.chat_id ?? '',
    });

    const submit = (e) => {
        e.preventDefault();

        put(route('settings.telegram.update'), {
            preserveScroll: true,
            onSuccess: () => setData('bot_token', ''),
        });
    };

    return (
        <>
            <Head title="Pengaturan Backup Telegram" />

            <SettingsShell success={success} error={error}>
                <section className="rounded-lg p-5 ring-1 ring-zinc-950/10 dark:ring-white/10">
                    <Subheading>Informasi Bot</Subheading>
                    <div className="mt-4">
                        <Deferred
                            data="botInfo"
                            fallback={
                                <p className="text-sm text-zinc-500 dark:text-zinc-400">
                                    Menghubungi Telegram...
                                </p>
                            }
                        >
                            {botInfo && <BotInfo botInfo={botInfo} />}
                        </Deferred>
                    </div>
                </section>

                <form
                    onSubmit={submit}
                    className="mt-6 rounded-lg p-5 ring-1 ring-zinc-950/10 dark:ring-white/10"
                >
                    <Fieldset>
                        <Subheading>Pengaturan Bot</Subheading>
                        <FieldGroup>
                            <Field>
                                <Label>Token Bot</Label>
                                <Description>
                                    Token dari @BotFather. Saat ini:{' '}
                                    {settings.bot_token_hint ? (
                                        <code>{settings.bot_token_hint}</code>
                                    ) : (
                                        '-'
                                    )}{' '}
                                    ({sourceLabel(settings.bot_token_source)}).
                                    Kosongkan untuk tetap memakai token saat
                                    ini. Token disimpan terenkripsi.
                                </Description>
                                <Input
                                    type="password"
                                    autoComplete="off"
                                    value={data.bot_token}
                                    onChange={(e) =>
                                        setData('bot_token', e.target.value)
                                    }
                                    placeholder="123456789:ABCdef..."
                                    invalid={Boolean(errors.bot_token)}
                                />
                                {errors.bot_token && (
                                    <ErrorMessage>
                                        {errors.bot_token}
                                    </ErrorMessage>
                                )}
                            </Field>

                            <Field>
                                <Label>
                                    Chat ID
                                    <RequiredMark />
                                </Label>
                                <Description>
                                    ID channel/grup tujuan (misalnya
                                    -1001234567890) atau @username channel. Saat
                                    ini: {sourceLabel(settings.chat_id_source)}.
                                    Bot harus sudah ditambahkan ke channel/grup
                                    tersebut.
                                </Description>
                                <Input
                                    value={data.chat_id}
                                    onChange={(e) =>
                                        setData('chat_id', e.target.value)
                                    }
                                    invalid={Boolean(errors.chat_id)}
                                />
                                {errors.chat_id && (
                                    <ErrorMessage>
                                        {errors.chat_id}
                                    </ErrorMessage>
                                )}
                            </Field>
                        </FieldGroup>
                    </Fieldset>

                    <div className="mt-6 flex justify-end">
                        <Button
                            type="submit"
                            disabled={processing}
                            className="cursor-pointer"
                        >
                            {processing ? 'Memeriksa ke Telegram...' : 'Simpan'}
                        </Button>
                    </div>
                </form>
            </SettingsShell>
        </>
    );
}
