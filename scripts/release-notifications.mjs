import { readFile, appendFile } from 'node:fs/promises';
import { pathToFileURL } from 'node:url';

class AutomationError extends Error {}

const appName = 'Apotek POS';
const sourceBranch = 'development';
const productionBranch = 'main';

const startMarker = '<!-- apotek-pos-release:start -->';
const endMarker = '<!-- apotek-pos-release:end -->';

function repositoryContext(env) {
    if (!/^[A-Za-z0-9_.-]+\/[A-Za-z0-9_.-]+$/.test(env.GITHUB_REPOSITORY ?? '')) {
throw new AutomationError('GITHUB_REPOSITORY is required.');
}

    if (!/^[a-f0-9]{40}$/.test(env.GITHUB_SHA ?? '')) {
throw new AutomationError('GITHUB_SHA is required.');
}

    for (const key of ['GITHUB_RUN_ID', 'GITHUB_RUN_ATTEMPT']) {
        if (!/^[1-9][0-9]*$/.test(env[key] ?? '')) {
throw new AutomationError(`${key} is required.`);
}
    }

    return {
        repository: env.GITHUB_REPOSITORY,
        sha: env.GITHUB_SHA,
        runId: env.GITHUB_RUN_ID,
        attempt: env.GITHUB_RUN_ATTEMPT,
        runUrl: `https://github.com/${env.GITHUB_REPOSITORY}/actions/runs/${env.GITHUB_RUN_ID}`,
    };
}

export function telegramCredentials(env) {
    const token = env.TELEGRAM_BOT_TOKEN ?? '';
    const chatId = env.TELEGRAM_CHAT_ID ?? '';

    if (token !== token.trim() || !/^[0-9]+:[A-Za-z0-9_-]+$/.test(token)) {
throw new AutomationError(
            'Set TELEGRAM_BOT_TOKEN in the notifications environment secrets.',
        );
}

    if (chatId !== chatId.trim() || !/^-?[0-9]+$/.test(chatId)) {
throw new AutomationError(
            'Set TELEGRAM_CHAT_ID in the notifications environment secrets.',
        );
}

    return { token, chatId };
}

export async function sendTelegram(
    credentials,
    text,
    buttons,
    fetcher = fetch,
) {
    let response;
    let result;

    try {
        response = await fetcher(
            `https://api.telegram.org/bot${credentials.token}/sendMessage`,
            {
                method: 'POST',
                signal: AbortSignal.timeout(20_000),
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    chat_id: credentials.chatId,
                    text,
                    link_preview_options: { is_disabled: true },
                    reply_markup: { inline_keyboard: [buttons] },
                }),
            },
        );
        result = await response.json();
    } catch {
        // Native fetch errors can contain the token-bearing URL. Never expose them.
        throw new AutomationError(
            'Telegram could not be reached. Check the notification job and retry it.',
        );
    }

    if (!response.ok || result?.ok !== true) {
throw new AutomationError(
            'Telegram rejected the notification. Check the environment secrets and bot access to the chat.',
        );
}
}

export function githubClient(token, fetcher = fetch) {
    if (!token) {
throw new AutomationError('GH_TOKEN is required.');
}

    return async (method, path, body) => {
        let response;

        try {
            response = await fetcher(`https://api.github.com${path}`, {
                method,
                signal: AbortSignal.timeout(20_000),
                headers: {
                    Accept: 'application/vnd.github+json',
                    Authorization: `Bearer ${token}`,
                    'Content-Type': 'application/json',
                    'X-GitHub-Api-Version': '2022-11-28',
                },
                ...(body ? { body: JSON.stringify(body) } : {}),
            });
        } catch {
            throw new AutomationError('GitHub could not be reached.');
        }

        if (!response.ok) {
            const error = new AutomationError(
                `GitHub request failed (HTTP ${response.status}). Check workflow permissions and repository settings.`,
            );
            error.status = response.status;

            throw error;
        }

        try {
            return await response.json();
        } catch {
            throw new AutomationError(
                'GitHub returned an unreadable response.',
            );
        }
    };
}

export function releaseBody(context) {
    return [
        startMarker,
        '## Siap untuk review production',
        '',
        `Quality Gate lulus untuk commit \`${context.sha}\`.`,
        `[Lihat hasil CI](${context.runUrl}) · attempt ${context.attempt}.`,
        '',
        `Review perubahan ${sourceBranch} → ${productionBranch} pada tab Files changed, lalu merge secara manual.`,
        'Deployment akan memverifikasi source/tree dan memakai digest image yang sudah diuji.',
        endMarker,
    ].join('\n');
}

export function updateManagedBody(body, block) {
    const current = body ?? '';
    const start = current.indexOf(startMarker);
    const end = current.indexOf(endMarker, start);

    // A pre-existing manual PR keeps its description; Telegram carries current CI.
    if (start < 0 || end < start) {
return current;
}

    return (
        current.slice(0, start) + block + current.slice(end + endMarker.length)
    );
}

function releasePr(pr, repository, sha) {
    return (
        pr?.state === 'open' &&
        Number.isSafeInteger(pr.number) &&
        pr.number > 0 &&
        pr.base?.ref === productionBranch &&
        pr.base?.repo?.full_name === repository &&
        pr.head?.ref === sourceBranch &&
        pr.head?.repo?.full_name === repository &&
        pr.head?.sha === sha
    );
}

export async function prepareReleasePr(context, api, notify) {
    const root = `/repos/${context.repository}`;
    const owner = context.repository.split('/')[0];
    const jobs = await api(
        'GET',
        `${root}/actions/runs/${context.runId}/attempts/${context.attempt}/jobs?per_page=100`,
    );

    if (
        !jobs.jobs?.some(
            (job) =>
                job.name === 'Quality Gate' &&
                job.head_sha === context.sha &&
                job.status === 'completed' &&
                job.conclusion === 'success',
        )
    ) {
throw new AutomationError(
            'A successful Quality Gate for this exact commit and attempt is required.',
        );
}

    const headPath = `${root}/git/ref/heads/${sourceBranch}`;
    const currentHead = async () => (await api('GET', headPath)).object?.sha;

    if ((await currentHead()) !== context.sha) {
return { skipped: 'Development has a newer commit; wait for its CI.' };
}

    const source = await api('GET', `${root}/git/commits/${context.sha}`);
    const productionRef = await api(
        'GET',
        `${root}/git/ref/heads/${productionBranch}`,
    );
    const production = await api(
        'GET',
        `${root}/git/commits/${productionRef.object.sha}`,
    );

    if (!source.tree?.sha || !production.tree?.sha) {
throw new AutomationError('Git tree information is incomplete.');
}

    if (source.tree.sha === production.tree.sha) {
return { skipped: 'Production already contains the tested contents.' };
}

    const listPath = `${root}/pulls?state=open&base=${productionBranch}&head=${encodeURIComponent(`${owner}:${sourceBranch}`)}&per_page=100`;
    const find = async () =>
        (await api('GET', listPath)).find(
            (pr) =>
                pr.head?.repo?.full_name === context.repository &&
                pr.head?.ref === sourceBranch &&
                pr.base?.ref === productionBranch &&
                pr.base?.repo?.full_name === context.repository,
        );
    let pr = await find();

    if ((await currentHead()) !== context.sha) {
return { skipped: 'Development advanced before PR creation.' };
}

    if (!pr) {
        try {
            pr = await api('POST', `${root}/pulls`, {
                head: sourceBranch,
                base: productionBranch,
                title: 'Deploy production',
                body: releaseBody(context),
                draft: false,
            });
        } catch (error) {
            // A manual PR may have been opened between the list and create calls.
            if (error.status !== 422) {
throw error;
}

            pr = await find();

            if (!pr) {
throw error;
}
        }
    }

    if (!releasePr(pr, context.repository, context.sha)) {
return { skipped: 'The PR no longer matches the tested source.' };
}

    const updated = updateManagedBody(pr.body, releaseBody(context));

    if (updated !== (pr.body ?? '')) {
await api('PATCH', `${root}/pulls/${pr.number}`, { body: updated });
}

    pr = await api('GET', `${root}/pulls/${pr.number}`);

    if (
        !releasePr(pr, context.repository, context.sha) ||
        (await currentHead()) !== context.sha
    ) {
return { skipped: 'The PR changed or was closed before notification.' };
}

    const url = `https://github.com/${context.repository}/pull/${pr.number}`;
    await notify(
        [
            `${appName} — PR siap direview`,
            'Quality Gate lulus.',
            `Commit: ${context.sha.slice(0, 7)}`,
            `PR #${pr.number}: ${url}`,
            `CI: ${context.runUrl}`,
            'Silakan review dan merge untuk memulai deployment production.',
        ].join('\n'),
        [
            { text: 'Review PR', url },
            { text: 'Lihat CI', url: context.runUrl },
        ],
    );

    return { number: pr.number, url };
}

export function deploymentNotification(context, event, verify, deploy) {
    const pr = event.pull_request;

    if (
        pr?.merged !== true ||
        pr.base?.ref !== productionBranch ||
        pr.base?.repo?.full_name !== context.repository ||
        !Number.isSafeInteger(pr.number) ||
        pr.number <= 0
    ) {
throw new AutomationError('A merged production PR is required.');
}

    const results = ['success', 'failure', 'cancelled', 'skipped'];

    if (!results.includes(verify) || !results.includes(deploy)) {
throw new AutomationError('Unknown deployment result.');
}

    let status;

    if (deploy === 'success' && verify === 'success') {
status = 'Deployment production berhasil.';
} else if (deploy === 'success') {
throw new AutomationError(
            'Deployment success requires successful CI verification.',
        );
} else if (verify === 'failure') {
status =
            'Rilis production diblokir: verifikasi CI gagal. Deployment tidak dijalankan.';
} else if (deploy === 'cancelled' || verify === 'cancelled') {
status = 'Deployment production dibatalkan.';
} else if (deploy === 'failure') {
status =
            'Deployment production gagal. Periksa log untuk melihat kondisi rollout.';
} else {
status = 'Deployment production tidak dijalankan.';
}

    const url = `https://github.com/${context.repository}/pull/${pr.number}`;

    return {
        text: [
            `${appName} — Hasil deployment`,
            status,
            `PR #${pr.number}: ${url}`,
            `Run: ${context.runUrl}`,
        ].join('\n'),
        buttons: [
            { text: 'Lihat deployment', url: context.runUrl },
            { text: 'Lihat PR', url },
        ],
    };
}

async function main() {
    const context = repositoryContext(process.env);
    const credentials = telegramCredentials(process.env);
    const notify = (text, buttons) => sendTelegram(credentials, text, buttons);
    let summary;

    if (process.argv[2] === 'pr') {
        if (
            process.env.GITHUB_EVENT_NAME !== 'push' ||
            process.env.GITHUB_REF !== `refs/heads/${sourceBranch}`
        ) {
throw new AutomationError(
                'PR automation only runs on development pushes.',
            );
}

        const result = await prepareReleasePr(
            context,
            githubClient(process.env.GH_TOKEN),
            notify,
        );
        summary =
            result.skipped ??
            `PR #${result.number}: ${result.url}\n\nTelegram notification sent.`;
    } else if (process.argv[2] === 'deploy') {
        if (process.env.GITHUB_EVENT_NAME !== 'pull_request') {
throw new AutomationError('A pull request event is required.');
}

        const event = JSON.parse(
            await readFile(process.env.GITHUB_EVENT_PATH, 'utf8'),
        );
        const message = deploymentNotification(
            context,
            event,
            process.env.VERIFY_RESULT,
            process.env.DEPLOY_RESULT,
        );
        await notify(message.text, message.buttons);
        summary = 'Deployment result sent to Telegram.';
    } else {
throw new AutomationError('Choose pr or deploy notification mode.');
}

    console.log(summary);

    if (process.env.GITHUB_STEP_SUMMARY) {
await appendFile(process.env.GITHUB_STEP_SUMMARY, `${summary}\n`);
}
}

if (
    process.argv[1] &&
    import.meta.url === pathToFileURL(process.argv[1]).href
) {
    try {
        await main();
    } catch (error) {
        // Only controlled messages, never native transport errors or response bodies.
        console.error(
            error instanceof AutomationError
                ? error.message
                : 'Release notification failed. Check the job configuration and retry it.',
        );
        process.exitCode = 1;
    }
}
