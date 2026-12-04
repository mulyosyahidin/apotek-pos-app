import {
    Pagination,
    PaginationList,
    PaginationNext,
    PaginationPage,
    PaginationPrevious,
} from '@/Components/Catalyst/pagination';

/**
 * Page links under a paginated table, up to three pages either side of the
 * current one; hidden when everything fits on one page. meta is
 * { current_page, total_pages, per_page, total_items } as the controllers
 * send it; pageHref(page) gives the link of a page.
 */
export default function TablePagination({
    meta,
    pageHref,
    className = 'mt-6',
}) {
    if (!meta || meta.total_items <= meta.per_page) {
        return null;
    }

    const current = meta.current_page;
    const pages = [];

    for (
        let page = Math.max(1, current - 3);
        page <= Math.min(meta.total_pages, current + 3);
        page++
    ) {
        pages.push(page);
    }

    return (
        <Pagination className={className}>
            <PaginationPrevious
                href={current > 1 ? pageHref(current - 1) : null}
            />
            <PaginationList>
                {pages.map((page) => (
                    <PaginationPage
                        key={page}
                        href={pageHref(page)}
                        current={page === current}
                    >
                        {page}
                    </PaginationPage>
                ))}
            </PaginationList>
            <PaginationNext
                href={current < meta.total_pages ? pageHref(current + 1) : null}
            />
        </Pagination>
    );
}
