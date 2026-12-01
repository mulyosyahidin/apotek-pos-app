import clsx from 'clsx';
import { Link } from '@inertiajs/react';

/**
 * Tab navigation between sibling pages. Each tab is its own page, so these
 * are links, not client-side panels.
 */
export default function PageTabs({ tabs, label }) {
    return (
        <nav
            aria-label={label}
            className="-mb-px flex gap-x-6 overflow-x-auto border-b border-zinc-950/10 dark:border-white/10"
        >
            {tabs.map((tab) => {
                const current = route().current(tab.routeName);

                return (
                    <Link
                        key={tab.routeName}
                        href={route(tab.routeName)}
                        aria-current={current ? 'page' : undefined}
                        className={clsx(
                            'whitespace-nowrap border-b-2 px-1 py-3 text-sm/6 font-medium',
                            current
                                ? 'border-zinc-900 text-zinc-950 dark:border-white dark:text-white'
                                : 'border-transparent text-zinc-500 hover:border-zinc-300 hover:text-zinc-700 dark:text-zinc-400 dark:hover:border-white/20 dark:hover:text-zinc-200',
                        )}
                    >
                        {tab.name}
                    </Link>
                );
            })}
        </nav>
    );
}
