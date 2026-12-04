import axios from 'axios';
import { useCallback, useEffect, useState } from 'react';
import { startCashierTour } from '@/Layouts/Includes/cashierTour';

// Same breakpoint as Tailwind's `lg`, where the sidebar becomes permanent.
const DESKTOP_QUERY = '(min-width: 1024px)';

// Users who closed the tour since the app was loaded. Pages restored from the
// browser history still carry the old `menu_tour_seen_at`.
const closedBy = new Set();

function useIsDesktop() {
    const [isDesktop, setIsDesktop] = useState(
        () => window.matchMedia(DESKTOP_QUERY).matches,
    );

    useEffect(() => {
        const query = window.matchMedia(DESKTOP_QUERY);
        const update = () => setIsDesktop(query.matches);

        query.addEventListener('change', update);

        return () => query.removeEventListener('change', update);
    }, []);

    return isDesktop;
}

/**
 * Runs the menu tour for a cashier who has not seen it yet. Returns
 * `startTour`, a function that replays it (null for other roles), and
 * `isTourRunning`, so the sidebar can keep every section open meanwhile.
 */
export default function useCashierTour(user, setSidebarOpen) {
    const isCashier = user.role === 'cashier';
    const isDesktop = useIsDesktop();
    const [isRunning, setIsRunning] = useState(
        () => isCashier && !user.menu_tour_seen_at && !closedBy.has(user.id),
    );

    useEffect(() => {
        if (!isRunning) {
            return;
        }

        // Leaving the page or crossing the breakpoint only stops the tour; it
        // counts as seen when the cashier skips or finishes it.
        return startCashierTour({
            isDesktop,
            setSidebarOpen,
            onClose: () => {
                closedBy.add(user.id);
                setIsRunning(false);
                // If this fails, the tour simply shows again next time.
                axios.post(route('menu-tour.seen')).catch(() => {});
            },
        });
    }, [isRunning, isDesktop, user.id, setSidebarOpen]);

    const replay = useCallback(() => setIsRunning(true), []);

    return { startTour: isCashier ? replay : null, isTourRunning: isRunning };
}
