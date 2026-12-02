import {
    Pagination,
    PaginationList,
    PaginationNext,
    PaginationPage,
    PaginationPrevious,
} from '@/Components/Catalyst/pagination';

/**
 * Page links of a report list; hidden when everything fits on one page.
 * `href(page)` builds the link of a page.
 */
export default function ReportPagination({ meta, href }) {
    const { current_page: current, total_pages: total } = meta;

    if (total <= 1) {
        return null;
    }

    const pages = [];

    for (
        let page = Math.max(1, current - 3);
        page <= Math.min(total, current + 3);
        page++
    ) {
        pages.push(page);
    }

    return (
        <Pagination className="mt-6">
            <PaginationPrevious href={current > 1 ? href(current - 1) : null} />
            <PaginationList>
                {pages.map((page) => (
                    <PaginationPage
                        key={page}
                        href={href(page)}
                        current={page === current}
                    >
                        {page}
                    </PaginationPage>
                ))}
            </PaginationList>
            <PaginationNext href={current < total ? href(current + 1) : null} />
        </Pagination>
    );
}
