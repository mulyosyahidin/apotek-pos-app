export const badgeClass =
    'inline-flex items-center rounded-md px-2 py-1 text-xs font-medium ring-1 ring-inset';

export const statusClass = {
    draft: 'bg-yellow-50 text-yellow-800 ring-yellow-600/20 dark:bg-yellow-500/10 dark:text-yellow-200 dark:ring-yellow-500/30',
    waiting_approval:
        'bg-blue-50 text-blue-700 ring-blue-600/20 dark:bg-blue-500/10 dark:text-blue-300 dark:ring-blue-500/30',
    ordered:
        'bg-indigo-50 text-indigo-700 ring-indigo-600/20 dark:bg-indigo-500/10 dark:text-indigo-300 dark:ring-indigo-500/30',
    partially_received:
        'bg-orange-50 text-orange-700 ring-orange-600/20 dark:bg-orange-500/10 dark:text-orange-300 dark:ring-orange-500/30',
    completed:
        'bg-green-50 text-green-700 ring-green-600/20 dark:bg-green-500/10 dark:text-green-300 dark:ring-green-500/30',
    closed: 'bg-zinc-100 text-zinc-700 ring-zinc-600/20 dark:bg-white/10 dark:text-zinc-200 dark:ring-white/20',
    cancelled:
        'bg-zinc-50 text-zinc-600 ring-zinc-500/20 dark:bg-white/5 dark:text-zinc-300 dark:ring-white/10',
};

// Not completed, closed or cancelled yet.
export const isOpenStatus = (status) =>
    ['draft', 'waiting_approval', 'ordered', 'partially_received'].includes(
        status,
    );
