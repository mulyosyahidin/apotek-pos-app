import { readFile } from 'node:fs/promises';
import { pathToFileURL } from 'node:url';

export function validateTestedImages(record, expected) {
    if (!record || record.schemaVersion !== 1) {
throw new Error('Unsupported tested-image metadata.');
}

    for (const key of [
        'repository',
        'sourceSha',
        'treeSha',
        'runId',
        'runAttempt',
    ]) {
        if (!expected[key] || record[key] !== expected[key]) {
throw new Error(`Tested-image metadata does not match ${key}.`);
}
    }

    if (!expected.platform || record.platform !== expected.platform) {
throw new Error(`Tested images must target ${expected.platform}.`);
}

    if (
        typeof expected.image !== 'string' ||
        expected.image !== expected.image.trim() ||
        !/^ghcr\.io\/[a-z0-9._/-]+$/.test(expected.image)
    ) {
throw new Error('Invalid expected image repository.');
}

    const digestLength = 'sha256:'.length + 64;

    for (const key of ['app']) {
        const prefix = `${expected.image}@`;

        if (
            typeof record[key] !== 'string' ||
            !record[key].startsWith(prefix) ||
            record[key].length !== prefix.length + digestLength ||
            !/^sha256:[a-f0-9]{64}$/.test(record[key].slice(prefix.length))
        ) {
throw new Error(`Invalid immutable ${key} image reference.`);
}
    }

    return { app: record.app };
}

if (
    process.argv[1] &&
    import.meta.url === pathToFileURL(process.argv[1]).href
) {
    const record = JSON.parse(await readFile(process.argv[2], 'utf8'));
    const images = validateTestedImages(record, {
        repository: process.env.GITHUB_REPOSITORY,
        sourceSha: process.env.SOURCE_SHA,
        treeSha: process.env.SOURCE_TREE,
        runId: process.env.CI_RUN_ID,
        runAttempt: process.env.CI_ATTEMPT,
        image: process.env.EXPECTED_IMAGE,
        platform: process.env.EXPECTED_PLATFORM,
    });
    console.log(`app=${images.app}`);
}
