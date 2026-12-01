import { Link, usePage } from '@inertiajs/react';

export default function GuestLayout({ children }) {
    const { store } = usePage().props;

    return (
        <div className="relative flex min-h-dvh flex-col items-center justify-center overflow-hidden bg-gradient-to-br from-green-100 via-green-200 to-green-300 px-4 py-8 dark:from-zinc-950 dark:via-zinc-900 dark:to-zinc-950 sm:px-6">
            <div className="absolute inset-0 z-0 opacity-20 dark:opacity-10">
                <svg
                    className="h-full w-full"
                    xmlns="http://www.w3.org/2000/svg"
                    preserveAspectRatio="none"
                >
                    <defs>
                        <pattern
                            id="circles"
                            x="0"
                            y="0"
                            width="40"
                            height="40"
                            patternUnits="userSpaceOnUse"
                        >
                            <circle
                                cx="10"
                                cy="10"
                                r="4"
                                className="fill-emerald-300 dark:fill-white"
                            />
                        </pattern>
                    </defs>
                    <rect width="100%" height="100%" fill="url(#circles)" />
                </svg>
            </div>

            <div className="z-10 flex flex-col items-center text-center">
                <Link href="/">
                    <img
                        alt="Logo"
                        src={
                            store?.web_logo_url ||
                            '/assets/images/logo-apotek.png'
                        }
                        className="h-20 w-20 object-contain sm:h-24 sm:w-24"
                    />
                </Link>
                {store?.name && (
                    <p className="mt-3 text-lg font-semibold text-emerald-950 dark:text-white">
                        {store.name}
                    </p>
                )}
            </div>

            <div className="z-10 mt-6 w-full max-w-md rounded-2xl bg-white p-6 shadow-lg dark:bg-gray-800 sm:p-8">
                {children}
            </div>
        </div>
    );
}
