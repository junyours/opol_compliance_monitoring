import { useEffect, useState } from 'react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, Link } from '@inertiajs/react';
import {
    ArrowLeftIcon,
    BookOpenIcon,
    BuildingOfficeIcon,
    DocumentArrowDownIcon,
    DocumentTextIcon,
    XMarkIcon,
} from '@heroicons/react/24/outline';

function formatDate(dateString) {
    if (!dateString) return 'N/A';

    return new Date(dateString).toLocaleDateString('en-US', {
        year: 'numeric',
        month: 'short',
        day: 'numeric',
        timeZone: 'Asia/Manila',
    });
}

export default function EstablishmentCertificates({ auth, establishment, certificates = [] }) {
    const [viewingCertificate, setViewingCertificate] = useState(null);

    useEffect(() => {
        if (!viewingCertificate) return undefined;

        const handleKeyDown = (event) => {
            if (event.key === 'Escape') setViewingCertificate(null);
        };

        window.addEventListener('keydown', handleKeyDown);
        return () => window.removeEventListener('keydown', handleKeyDown);
    }, [viewingCertificate]);

    return (
        <AuthenticatedLayout
            user={auth.user}
            header={
                <div className="flex items-center gap-3">
                    <div className="rounded-xl bg-gradient-to-br from-blue-500 to-blue-600 p-2 shadow-lg">
                        <BuildingOfficeIcon className="h-6 w-6 text-white" />
                    </div>
                    <div>
                        <h2 className="text-2xl font-bold text-gray-900">Generated Certificates</h2>
                        <p className="text-sm text-gray-500">{establishment.name}</p>
                    </div>
                </div>
            }
        >
            <Head title={`Certificates - ${establishment.name}`} />

            <div className="w-full space-y-4 px-4 sm:px-6 lg:px-8">
                <Link
                    href="/admin/establishments"
                    className="inline-flex items-center gap-2 text-sm font-medium text-blue-700 hover:text-blue-900"
                >
                    <ArrowLeftIcon className="h-4 w-4" />
                    Back to Establishments
                </Link>

                <section className="overflow-hidden rounded-lg border border-gray-100 bg-white shadow-sm">
                    <div className="flex items-center justify-between border-b border-gray-200 bg-gray-50 px-5 py-4">
                        <div>
                            <h3 className="text-base font-semibold text-gray-900">Certificate history</h3>
                            <p className="mt-1 text-sm text-gray-500">
                                {establishment.address || 'No address on file'}
                            </p>
                        </div>
                        <span className="rounded-full bg-blue-50 px-3 py-1 text-sm font-medium text-blue-700">
                            {certificates.length} {certificates.length === 1 ? 'certificate' : 'certificates'}
                        </span>
                    </div>

                    {certificates.length === 0 ? (
                        <div className="px-6 py-14 text-center">
                            <DocumentTextIcon className="mx-auto h-10 w-10 text-gray-400" />
                            <p className="mt-3 text-sm font-medium text-gray-900">No certificates generated</p>
                            <p className="mt-1 text-sm text-gray-500">
                                Generated environmental clearances for this establishment will appear here.
                            </p>
                        </div>
                    ) : (
                        <div className="overflow-x-auto">
                            <table className="min-w-full divide-y divide-gray-200">
                                <thead className="bg-white">
                                    <tr className="text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
                                        <th className="px-5 py-3">Clearance No.</th>
                                        <th className="px-5 py-3">Business Type</th>
                                        <th className="px-5 py-3">Issued</th>
                                        <th className="px-5 py-3">Expires</th>
                                        <th className="px-5 py-3">Certificate</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-gray-100">
                                    {certificates.map((certificate) => (
                                        <tr key={certificate.id} className="text-sm text-gray-700">
                                            <td className="whitespace-nowrap px-5 py-4 font-medium text-gray-900">
                                                {certificate.clearance_number}
                                            </td>
                                            <td className="px-5 py-4">{certificate.business_type_name}</td>
                                            <td className="whitespace-nowrap px-5 py-4">{formatDate(certificate.issued_at)}</td>
                                            <td className="whitespace-nowrap px-5 py-4">{formatDate(certificate.expires_at)}</td>
                                            <td className="px-5 py-4">
                                                <div className="flex items-center gap-4">
                                                    <button
                                                        type="button"
                                                        onClick={() => setViewingCertificate(certificate)}
                                                        className="inline-flex items-center gap-1 font-medium text-indigo-700 hover:text-indigo-900"
                                                    >
                                                        <BookOpenIcon className="h-4 w-4" />
                                                        View Certificate
                                                    </button>
                                                    <a
                                                        href={`/admin/clearance-certificates/${certificate.id}/download`}
                                                        className="inline-flex items-center gap-1 font-medium text-blue-700 hover:text-blue-900"
                                                    >
                                                        <DocumentArrowDownIcon className="h-4 w-4" />
                                                        Download
                                                    </a>
                                                </div>
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}
                </section>
            </div>

            {viewingCertificate && (
                <div
                    className="fixed inset-0 z-[100] flex items-center justify-center bg-slate-950/90 p-3 backdrop-blur-md sm:p-6"
                    role="dialog"
                    aria-modal="true"
                    aria-label={`Certificate ${viewingCertificate.clearance_number}`}
                >
                    <div className="absolute inset-0" onClick={() => setViewingCertificate(null)} />
                    <div className="relative z-10 flex h-[min(90vh,900px)] w-full max-w-7xl flex-col overflow-hidden rounded-2xl border border-white/15 bg-slate-900 shadow-2xl">
                        <div className="flex shrink-0 items-center justify-between border-b border-white/10 bg-slate-900 px-4 py-3 text-white sm:px-6">
                            <div className="min-w-0">
                                <p className="truncate text-sm font-semibold sm:text-base">
                                    Environmental Clearance · {viewingCertificate.clearance_number}
                                </p>
                                <p className="truncate text-xs text-slate-400">{establishment.name}</p>
                            </div>
                            <div className="ml-4 flex shrink-0 items-center gap-2">
                                <a
                                    href={`/admin/clearance-certificates/${viewingCertificate.id}/download`}
                                    className="inline-flex items-center gap-2 rounded-lg bg-white/10 px-3 py-2 text-sm font-medium text-white transition hover:bg-white/20"
                                >
                                    <DocumentArrowDownIcon className="h-4 w-4" />
                                    <span className="hidden sm:inline">Download</span>
                                </a>
                                <button
                                    type="button"
                                    onClick={() => setViewingCertificate(null)}
                                    className="rounded-lg p-2 text-slate-300 transition hover:bg-white/10 hover:text-white"
                                    aria-label="Close certificate viewer"
                                >
                                    <XMarkIcon className="h-5 w-5" />
                                </button>
                            </div>
                        </div>

                        <div className="certificate-book-stage relative min-h-0 flex-1 p-3 sm:p-6">
                            <div className="certificate-book-spread grid h-full overflow-hidden rounded-lg bg-[#f7f3e9] shadow-[0_25px_70px_rgba(0,0,0,0.5)] lg:grid-cols-[minmax(220px,0.72fr)_minmax(0,1.28fr)]">
                                <aside className="relative hidden flex-col justify-between overflow-hidden border-r border-amber-900/10 bg-gradient-to-br from-[#faf7ef] via-[#f2ead8] to-[#e9ddc4] p-8 text-slate-800 lg:flex">
                                    <div className="absolute inset-y-0 right-0 w-8 bg-gradient-to-l from-black/10 to-transparent" />
                                    <div>
                                        <div className="mb-10 flex h-12 w-12 items-center justify-center rounded-full border border-amber-800/30 text-amber-900">
                                            <BuildingOfficeIcon className="h-6 w-6" />
                                        </div>
                                        <p className="text-xs font-semibold uppercase tracking-[0.25em] text-amber-900/70">
                                            Environmental Clearance
                                        </p>
                                        <h3 className="mt-4 font-serif text-3xl leading-tight">
                                            Certificate of Compliance
                                        </h3>
                                        <div className="mt-6 h-px w-16 bg-amber-800/40" />
                                    </div>
                                    <div className="space-y-3">
                                        <p className="text-xs uppercase tracking-widest text-slate-500">Issued to</p>
                                        <p className="font-semibold">{establishment.name}</p>
                                        <p className="text-sm text-slate-600">{viewingCertificate.business_type_name}</p>
                                        <p className="pt-4 font-mono text-sm text-slate-500">
                                            No. {viewingCertificate.clearance_number}
                                        </p>
                                    </div>
                                </aside>
                                <div className="relative min-h-0 bg-white">
                                    <iframe
                                        key={viewingCertificate.id}
                                        title={`Environmental clearance ${viewingCertificate.clearance_number}`}
                                        src={`/admin/clearance-certificates/${viewingCertificate.id}/preview`}
                                        className="h-full w-full border-0 bg-white"
                                    />
                                </div>
                            </div>

                            <div
                                key={`cover-${viewingCertificate.id}`}
                                className="certificate-book-cover absolute inset-3 z-20 overflow-hidden rounded-lg border border-amber-100/20 bg-gradient-to-br from-indigo-950 via-slate-900 to-indigo-950 shadow-[0_30px_90px_rgba(0,0,0,0.65)] sm:inset-6"
                                aria-hidden="true"
                            >
                                <div className="absolute inset-3 rounded-md border border-amber-200/30 sm:inset-5" />
                                <div className="relative flex h-full flex-col items-center justify-center px-6 text-center text-amber-50">
                                    <div className="mb-6 flex h-16 w-16 items-center justify-center rounded-full border border-amber-200/40 bg-white/5">
                                        <BookOpenIcon className="h-8 w-8 text-amber-200" />
                                    </div>
                                    <p className="text-xs font-semibold uppercase tracking-[0.35em] text-amber-200/80">
                                        Official Document
                                    </p>
                                    <h3 className="mt-4 max-w-xl font-serif text-3xl font-semibold sm:text-5xl">
                                        Environmental Clearance
                                    </h3>
                                    <p className="mt-4 text-sm text-amber-100/70">{establishment.name}</p>
                                    <div className="my-6 h-px w-24 bg-amber-200/40" />
                                    <p className="font-mono text-sm tracking-wider text-amber-100/80">
                                        {viewingCertificate.clearance_number}
                                    </p>
                                </div>
                                <div className="absolute inset-y-0 left-0 w-4 bg-gradient-to-r from-black/40 to-transparent" />
                            </div>
                        </div>
                    </div>
                    <style>{`
                        .certificate-book-stage { perspective: 1800px; }
                        .certificate-book-cover {
                            transform-origin: left center;
                            backface-visibility: hidden;
                            animation: certificate-book-open 900ms cubic-bezier(.2,.72,.18,1) forwards;
                        }
                        @keyframes certificate-book-open {
                            0% { transform: rotateY(0deg); }
                            65% { transform: rotateY(-118deg); }
                            100% { transform: rotateY(-108deg); opacity: 0; visibility: hidden; }
                        }
                        @media (prefers-reduced-motion: reduce) {
                            .certificate-book-cover { animation-duration: 1ms; }
                        }
                    `}</style>
                </div>
            )}
        </AuthenticatedLayout>
    );
}
