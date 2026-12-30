// SPDX-License-Identifier: GPL-3.0-or-later
// Both ends check the same contract. The recipient must still validate uploads on its server.
export function checkFile(file, rules) {
    if (typeof file.name !== 'string' || !file.name || file.name.startsWith('.') ||
        /[\/\\\p{Cc}\p{Cf}]/u.test(file.name) || file.name.includes('..')) return 'BadName';
    const ext = /\.([a-z0-9]+)$/i.exec(file.name)?.[1]?.toLowerCase();
    if (!rules.accept.includes(ext)) return 'ApiType';
    const bytes = Number(file.size);
    if (!Number.isSafeInteger(bytes) || bytes < 1) return 'EmptySource';
    if (bytes > rules.maxFileBytes) return 'TooLarge';
    return '';
}

export function checkBatch(files, rules) {
    if (!files.length) return 'Empty';
    if (files.length > rules.maxFiles) return 'ApiCount';
    let total = 0;
    for (const file of files) {
        const problem = checkFile(file, rules);
        if (problem) return problem;
        total += Number(file.size);
    }
    return total > rules.maxTotalBytes ? 'ApiTotal' : '';
}
