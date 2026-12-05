import {
    Dropdown,
    DropdownButton,
    DropdownItem,
    DropdownLabel,
    DropdownMenu,
} from '@/Components/Catalyst/dropdown';

import {
    ArrowRightStartOnRectangleIcon,
    ChevronUpIcon,
    MoonIcon,
    QuestionMarkCircleIcon,
    SunIcon,
    UserCircleIcon,
} from '@heroicons/react/16/solid';
import {
    AcademicCapIcon,
    ArchiveBoxXMarkIcon,
    BeakerIcon,
    ChartPieIcon,
    CircleStackIcon,
    ClockIcon,
    ClipboardDocumentCheckIcon,
    ClipboardDocumentListIcon,
    Cog6ToothIcon,
    CreditCardIcon,
    CubeIcon,
    DocumentTextIcon,
    HomeIcon,
    IdentificationIcon,
    InboxArrowDownIcon,
    MapPinIcon,
    ScaleIcon,
    Squares2X2Icon,
    TagIcon,
    TruckIcon,
    UserGroupIcon,
} from '@heroicons/react/20/solid';
import { useEffect, useState } from 'react';
import { SidebarLayout } from '@/Layouts/Includes/SidebarLayout';
import {
    Navbar,
    NavbarItem,
    NavbarSection,
    NavbarSpacer,
} from '@/Components/Catalyst/navbar';
import { Avatar } from '@/Components/Catalyst/avatar';
import {
    Sidebar,
    SidebarBody,
    SidebarFooter,
    SidebarHeader,
    SidebarItem,
    SidebarLabel,
    SidebarSection,
} from '@/Components/Catalyst/sidebar';
import { usePage } from '@inertiajs/react';
import useCashierTour from '@/Layouts/Includes/useCashierTour';
import SidebarMenuSection from '@/Layouts/Includes/SidebarMenuSection';

function AccountDropdownMenu({
    anchor,
    isDarkMode,
    onSwitchMode,
    onStartTour,
}) {
    return (
        <DropdownMenu className="min-w-64" anchor={anchor}>
            <DropdownItem href={route('profile.edit')}>
                <UserCircleIcon />
                <DropdownLabel>Akun Saya</DropdownLabel>
            </DropdownItem>
            <DropdownItem onClick={onSwitchMode}>
                {isDarkMode ? <SunIcon /> : <MoonIcon />}
                <DropdownLabel>Switch Mode</DropdownLabel>
            </DropdownItem>
            {onStartTour && (
                <DropdownItem onClick={onStartTour}>
                    <QuestionMarkCircleIcon />
                    <DropdownLabel>Tur Pengenalan</DropdownLabel>
                </DropdownItem>
            )}
            <DropdownItem href={route('logout')} as={'button'} method={'post'}>
                <ArrowRightStartOnRectangleIcon />
                <DropdownLabel>Keluar</DropdownLabel>
            </DropdownItem>
        </DropdownMenu>
    );
}

function prefersDarkMode() {
    const storedTheme = localStorage.getItem('theme');

    return storedTheme
        ? storedTheme === 'dark'
        : window.matchMedia('(prefers-color-scheme: dark)').matches;
}

// Every page renders its own AdminLayout, so the sidebar is mounted again on
// each visit and its scroll position has to be kept outside the component.
let sidebarScrollTop = 0;

function rememberSidebarScroll(event) {
    sidebarScrollTop = event.currentTarget.scrollTop;
}

// Used as a ref, so it also runs when the mobile sidebar is opened. Restores
// the last position, then scrolls further only if the current menu item is
// still out of view (e.g. after opening a page by its URL).
function revealCurrentItem(body) {
    if (!body) {
        return;
    }

    body.scrollTop = sidebarScrollTop;

    const item = body.querySelector('[data-current]');

    if (!item) {
        return;
    }

    const bodyRect = body.getBoundingClientRect();
    const itemRect = item.getBoundingClientRect();

    if (itemRect.top < bodyRect.top || itemRect.bottom > bodyRect.bottom) {
        body.scrollTop +=
            itemRect.top -
            bodyRect.top -
            (bodyRect.height - itemRect.height) / 2;
    }
}

export default function AdminLayout({ children }) {
    let pathname = window.location.pathname;
    const { auth, store, expiryAttentionCount } = usePage().props;
    const isAdmin = auth.user.role === 'admin';
    const [isDarkMode, setIsDarkMode] = useState(prefersDarkMode);
    const [showSidebar, setShowSidebar] = useState(false);
    const { startTour, isTourRunning } = useCashierTour(
        auth.user,
        setShowSidebar,
    );

    useEffect(() => {
        document.documentElement.classList.toggle('dark', isDarkMode);
    }, [isDarkMode]);

    // The expiry counter, on its menu item and on the Stok heading while
    // that section is collapsed.
    const expiryBadge = expiryAttentionCount > 0 && (
        <span
            className="ml-auto rounded-full bg-red-600 px-1.5 text-xs/5 font-semibold tabular-nums text-white"
            title={`${expiryAttentionCount} batch belum ditindaklanjuti`}
        >
            {expiryAttentionCount > 99 ? '99+' : expiryAttentionCount}
        </span>
    );

    const switchMode = () => {
        const nextMode = !isDarkMode;

        localStorage.setItem('theme', nextMode ? 'dark' : 'light');
        setIsDarkMode(nextMode);
    };

    return (
        <SidebarLayout
            showSidebar={showSidebar}
            setShowSidebar={setShowSidebar}
            navbar={
                <Navbar>
                    <NavbarSpacer />
                    <NavbarSection>
                        <Dropdown>
                            <DropdownButton as={NavbarItem} data-tour="account">
                                <Avatar
                                    src={'/assets/images/user-1.jpg'}
                                    square
                                />
                            </DropdownButton>
                            <AccountDropdownMenu
                                anchor="bottom end"
                                isDarkMode={isDarkMode}
                                onSwitchMode={switchMode}
                                onStartTour={startTour}
                            />
                        </Dropdown>
                    </NavbarSection>
                </Navbar>
            }
            sidebar={
                <Sidebar>
                    <SidebarHeader>
                        <Dropdown>
                            <DropdownButton as={SidebarItem}>
                                {/* The store's own logo and name from
                                    Pengaturan, else the defaults. */}
                                {store?.web_logo_url ? (
                                    <Avatar
                                        src={store.web_logo_url}
                                        alt=""
                                        square
                                    />
                                ) : (
                                    <Avatar src="/assets/images/catalyst.svg" />
                                )}
                                <SidebarLabel>
                                    {store?.name || 'Kasir Apotek'}
                                </SidebarLabel>
                            </DropdownButton>
                        </Dropdown>
                    </SidebarHeader>

                    <SidebarBody
                        ref={revealCurrentItem}
                        onScroll={rememberSidebarScroll}
                    >
                        {/* Grouped by task, most used first. Sections whose
                            items are all admin-only are hidden for cashiers. */}
                        <SidebarSection>
                            <SidebarItem
                                data-tour="menu-pos"
                                href={route('pos')}
                                current={pathname === '/pos'}
                            >
                                <HomeIcon />
                                <SidebarLabel>Kasir</SidebarLabel>
                            </SidebarItem>
                        </SidebarSection>

                        <SidebarMenuSection
                            id="sales"
                            title="Penjualan"
                            collapsible={false}
                        >
                            {isAdmin ? (
                                <SidebarItem
                                    href={route('reports.index')}
                                    current={pathname.startsWith('/reports')}
                                >
                                    <ChartPieIcon />
                                    <SidebarLabel>
                                        Laporan Penjualan
                                    </SidebarLabel>
                                </SidebarItem>
                            ) : (
                                <SidebarItem
                                    data-tour="menu-my-transactions"
                                    href={route('my-transactions.index')}
                                    current={pathname.startsWith(
                                        '/my-transactions',
                                    )}
                                >
                                    <ClipboardDocumentListIcon />
                                    <SidebarLabel>Transaksi Saya</SidebarLabel>
                                </SidebarItem>
                            )}
                        </SidebarMenuSection>

                        <SidebarMenuSection
                            id="products"
                            title="Produk"
                            forceOpen={isTourRunning}
                        >
                            <SidebarItem
                                data-tour="menu-products"
                                href={route('products.index')}
                                current={pathname.startsWith('/products')}
                            >
                                <CubeIcon />
                                <SidebarLabel>Produk</SidebarLabel>
                            </SidebarItem>

                            <SidebarItem
                                data-tour="menu-product-groups"
                                href={route('product-groups.index')}
                                current={pathname.startsWith('/product-groups')}
                            >
                                <TagIcon />
                                <SidebarLabel>Grup Produk</SidebarLabel>
                            </SidebarItem>

                            {isAdmin && (
                                <SidebarItem
                                    href={route('suppliers.index')}
                                    current={pathname.startsWith('/suppliers')}
                                >
                                    <TruckIcon />
                                    <SidebarLabel>Supplier</SidebarLabel>
                                </SidebarItem>
                            )}

                            {isAdmin && (
                                <SidebarItem
                                    href={route('drug-classes.index')}
                                    current={pathname.startsWith(
                                        '/drug-classes',
                                    )}
                                >
                                    <BeakerIcon />
                                    <SidebarLabel>Golongan Obat</SidebarLabel>
                                </SidebarItem>
                            )}

                            {isAdmin && (
                                <SidebarItem
                                    href={route('drug-categories.index')}
                                    current={pathname.startsWith(
                                        '/drug-categories',
                                    )}
                                >
                                    <Squares2X2Icon />
                                    <SidebarLabel>Kategori Obat</SidebarLabel>
                                </SidebarItem>
                            )}

                            {isAdmin && (
                                <SidebarItem
                                    href={route('units.index')}
                                    current={pathname.startsWith('/units')}
                                >
                                    <ScaleIcon />
                                    <SidebarLabel>Satuan</SidebarLabel>
                                </SidebarItem>
                            )}

                            {isAdmin && (
                                <SidebarItem
                                    href={route('shelves.index')}
                                    current={pathname.startsWith('/shelves')}
                                >
                                    <MapPinIcon />
                                    <SidebarLabel>Etalase</SidebarLabel>
                                </SidebarItem>
                            )}
                        </SidebarMenuSection>

                        <SidebarMenuSection
                            id="purchasing"
                            title="Pembelian"
                            forceOpen={isTourRunning}
                        >
                            <SidebarItem
                                data-tour="menu-purchase-orders"
                                href={route('purchase-orders.index')}
                                current={pathname.startsWith(
                                    '/purchase-orders',
                                )}
                            >
                                <DocumentTextIcon />
                                <SidebarLabel>Pemesanan</SidebarLabel>
                            </SidebarItem>

                            <SidebarItem
                                data-tour="menu-stock-events"
                                href={route('stock-events.index')}
                                current={pathname.startsWith('/stock-events')}
                            >
                                <InboxArrowDownIcon />
                                <SidebarLabel>Penerimaan Barang</SidebarLabel>
                            </SidebarItem>
                        </SidebarMenuSection>

                        <SidebarMenuSection
                            id="stock"
                            title="Stok"
                            forceOpen={isTourRunning}
                            badge={expiryBadge}
                        >
                            <SidebarItem
                                data-tour="menu-stock-outs"
                                href={route('stock-outs.index')}
                                current={pathname.startsWith('/stock-outs')}
                            >
                                <ArchiveBoxXMarkIcon />
                                <SidebarLabel>Barang Keluar</SidebarLabel>
                            </SidebarItem>

                            <SidebarItem
                                data-tour="menu-expiry"
                                href={route('expiry.index')}
                                current={pathname.startsWith('/expiry')}
                            >
                                <ClockIcon />
                                <SidebarLabel>Pantau Kedaluwarsa</SidebarLabel>
                                {expiryBadge}
                            </SidebarItem>

                            <SidebarItem
                                data-tour="menu-stock-opnames"
                                href={route('stock-opnames.index')}
                                current={pathname.startsWith('/stock-opnames')}
                            >
                                <ClipboardDocumentCheckIcon />
                                <SidebarLabel>Stok Opname</SidebarLabel>
                            </SidebarItem>
                        </SidebarMenuSection>

                        {isAdmin && (
                            <SidebarMenuSection
                                id="sales-settings"
                                title="Pengaturan Penjualan"
                                forceOpen={isTourRunning}
                            >
                                <SidebarItem
                                    href={route('customer-types.index')}
                                    current={pathname.startsWith(
                                        '/customer-types',
                                    )}
                                >
                                    <IdentificationIcon />
                                    <SidebarLabel>Tipe Pembeli</SidebarLabel>
                                </SidebarItem>
                                <SidebarItem
                                    href={route('payment-methods.index')}
                                    current={pathname.startsWith(
                                        '/payment-methods',
                                    )}
                                >
                                    <CreditCardIcon />
                                    <SidebarLabel>
                                        Metode Pembayaran
                                    </SidebarLabel>
                                </SidebarItem>
                            </SidebarMenuSection>
                        )}

                        {isAdmin && (
                            <SidebarMenuSection
                                id="administration"
                                title="Administrasi"
                                forceOpen={isTourRunning}
                            >
                                <SidebarItem
                                    href={route('cashiers.index')}
                                    current={pathname.startsWith('/cashiers')}
                                >
                                    <UserGroupIcon />
                                    <SidebarLabel>Pengguna Kasir</SidebarLabel>
                                </SidebarItem>
                                <SidebarItem
                                    href={route('pharmacists.index')}
                                    current={pathname.startsWith(
                                        '/pharmacists',
                                    )}
                                >
                                    <AcademicCapIcon />
                                    <SidebarLabel>Apoteker</SidebarLabel>
                                </SidebarItem>
                                <SidebarItem
                                    href={route('backups.index')}
                                    current={pathname.startsWith('/backups')}
                                >
                                    <CircleStackIcon />
                                    <SidebarLabel>Backup Data</SidebarLabel>
                                </SidebarItem>
                                <SidebarItem
                                    href={route('settings.edit')}
                                    current={pathname.startsWith('/settings')}
                                >
                                    <Cog6ToothIcon />
                                    <SidebarLabel>Pengaturan</SidebarLabel>
                                </SidebarItem>
                            </SidebarMenuSection>
                        )}
                    </SidebarBody>

                    <SidebarFooter className="max-lg:hidden">
                        <Dropdown>
                            <DropdownButton
                                as={SidebarItem}
                                data-tour="account"
                            >
                                <span className="flex min-w-0 items-center gap-3">
                                    <Avatar
                                        src={'/assets/images/user-1.jpg'}
                                        className="size-10"
                                        square
                                        alt=""
                                    />
                                    <span className="min-w-0">
                                        <span className="block truncate text-sm/5 font-medium text-zinc-950 dark:text-white">
                                            {auth.user.name}
                                        </span>
                                        <span className="block truncate text-xs/5 font-normal text-zinc-500 dark:text-zinc-400">
                                            {auth.user.email}
                                        </span>
                                    </span>
                                </span>
                                <ChevronUpIcon />
                            </DropdownButton>
                            <AccountDropdownMenu
                                anchor="top start"
                                isDarkMode={isDarkMode}
                                onSwitchMode={switchMode}
                                onStartTour={startTour}
                            />
                        </Dropdown>
                    </SidebarFooter>
                </Sidebar>
            }
        >
            {children}
        </SidebarLayout>
    );
}
