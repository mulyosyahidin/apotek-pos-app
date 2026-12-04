import { ChevronDownIcon } from '@heroicons/react/16/solid';
import clsx from 'clsx';
import { Children, useId, useState } from 'react';
import { SidebarHeading, SidebarSection } from '@/Components/Catalyst/sidebar';

const storageKey = (id) => `sidebar-section:${id}`;

function isStoredCollapsed(id) {
    try {
        return localStorage.getItem(storageKey(id)) === 'collapsed';
    } catch {
        return false;
    }
}

function storeCollapsed(id, collapsed) {
    try {
        if (collapsed) {
            localStorage.setItem(storageKey(id), 'collapsed');
        } else {
            localStorage.removeItem(storageKey(id));
        }
    } catch {
        // Without storage the section simply opens again on the next page.
    }
}

/**
 * A sidebar section with a heading that collapses it, unless `collapsible`
 * is false. The choice is kept per section (`id`) in localStorage, so it
 * survives page visits.
 *
 * The section is always open while it holds the current page, and while
 * `forceOpen` is set (the menu tour must reach every item). `badge` is shown
 * next to the heading only while the section is collapsed, so a hidden item's
 * counter stays visible.
 */
export default function SidebarMenuSection({
    id,
    title,
    collapsible = true,
    forceOpen = false,
    badge = null,
    children,
}) {
    // Drops the items hidden by a condition (false / null).
    const items = Children.toArray(children);
    const panelId = useId();
    const holdsCurrent = items.some((item) => item.props?.current);
    const [collapsed, setCollapsed] = useState(
        () => !holdsCurrent && isStoredCollapsed(id),
    );

    if (!collapsible) {
        return (
            <SidebarSection>
                <SidebarHeading>{title}</SidebarHeading>
                {items}
            </SidebarSection>
        );
    }

    const open = forceOpen || !collapsed;

    const toggle = () => {
        const next = !collapsed;

        setCollapsed(next);
        storeCollapsed(id, next);
    };

    return (
        <SidebarSection>
            <h3 className="mb-1">
                <button
                    type="button"
                    onClick={toggle}
                    aria-expanded={open}
                    aria-controls={panelId}
                    className="flex w-full cursor-pointer items-center gap-2 rounded-md px-2 text-left text-xs/6 font-medium text-zinc-500 hover:text-zinc-950 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-500 dark:text-zinc-400 dark:hover:text-white"
                >
                    <span className="min-w-0 flex-1 truncate">{title}</span>
                    {!open && badge}
                    <ChevronDownIcon
                        aria-hidden="true"
                        className={clsx(
                            'size-4 shrink-0 transition-transform',
                            !open && '-rotate-90',
                        )}
                    />
                </button>
            </h3>
            {/* A class, not the hidden attribute: `flex` would override it. */}
            <div
                id={panelId}
                className={clsx(open ? 'flex' : 'hidden', 'flex-col gap-0.5')}
            >
                {items}
            </div>
        </SidebarSection>
    );
}
