import { useEffect, useMemo, useState } from 'react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, Link } from '@inertiajs/react';
import {
    ArrowDownTrayIcon,
    ArrowLeftIcon,
    BuildingOffice2Icon,
    CalendarDaysIcon,
    ChevronRightIcon,
    DocumentTextIcon,
    EyeIcon,
    FolderIcon,
    MagnifyingGlassIcon,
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

function CertificatePreview({ certificate, onClose }) {
    useEffect(() => {
        const handleKeyDown = (event) => {
            if (event.key === 'Escape') onClose();
        };

        window.addEventListener('keydown', handleKeyDown);
        return () => window.removeEventListener('keydown', handleKeyDown);
    }, [onClose]);

    return (
        <div
            className="fixed inset-0 z-[100] flex items-center justify-center bg-slate-950/80 p-3 backdrop-blur-sm sm:p-6"
            role="dialog"
            aria-modal="true"
            aria-label={`Certificate ${certificate.clearance_number}`}
        >
            <button
                type="button"
                className="absolute inset-0 h-full w-full cursor-default"
                aria-label="Close certificate preview"
                onClick={onClose}
            />
            <section className="relative z-10 flex h-[min(90vh,900px)] w-full max-w-6xl flex-col overflow-hidden rounded-2xl bg-white shadow-2xl">
                <header className="flex items-center justify-between gap-4 border-b border-slate-200 px-4 py-3 sm:px-6">
                    <div className="min-w-0">
                        <p className="truncate text-sm font-semibold text-slate-900">
                            Environmental clearance · {certificate.clearance_number}
                        </p>
                        <p className="truncate text-xs text-slate-500">{certificate.establishment_name}</p>
                    </div>
                    <div className="flex shrink-0 items-center gap-2">
                        <a
                            href={route('admin.clearance-certificates.download', certificate.id)}
                            className="inline-flex items-center gap-2 rounded-lg bg-blue-700 px-3 py-2 text-sm font-semibold text-white transition hover:bg-blue-800"
                        >
                            <ArrowDownTrayIcon className="h-4 w-4" />
                            <span className="hidden sm:inline">Download</span>
                        </a>
                        <button
                            type="button"
                            onClick={onClose}
                            aria-label="Close preview"
                            className="rounded-lg p-2 text-slate-500 transition hover:bg-slate-100 hover:text-slate-900"
                        >
                            <XMarkIcon className="h-5 w-5" />
                        </button>
                    </div>
                </header>
                <iframe
                    title={`Environmental clearance ${certificate.clearance_number}`}
                    src={route('admin.clearance-certificates.preview', certificate.id)}
                    className="min-h-0 flex-1 border-0 bg-slate-100"
                />
            </section>
        </div>
    );
}

export default function CertificateArchive({
    auth,
    years = [],
    totalCertificates = 0,
    selectedYear = null,
    certificates = [],
}) {
    const [search, setSearch] = useState('');
    const [startDate, setStartDate] = useState('');
    const [endDate, setEndDate] = useState('');
    const [viewingCertificate, setViewingCertificate] = useState(null);

    const filteredYears = useMemo(
        () => years.filter(({ year }) => String(year).includes(search.trim())),
        [years, search],
    );
    const dateFilteredCertificates = useMemo(
        () => certificates.filter((certificate) => {
            const issuedDate = certificate.issued_at?.slice(0, 10);
            const matchesStart = !startDate || issuedDate >= startDate;
            const matchesEnd = !endDate || issuedDate <= endDate;

            return matchesStart && matchesEnd;
        }),
        [certificates, startDate, endDate],
    );
    const filteredCertificates = useMemo(() => {
        const query = search.trim().toLowerCase();
        if (!query) return dateFilteredCertificates;

        return dateFilteredCertificates.filter((certificate) => [
            certificate.clearance_number,
            certificate.establishment_name,
            certificate.business_type_name,
        ].some((value) => value?.toLowerCase().includes(query)));
    }, [dateFilteredCertificates, search]);

    const isYearView = selectedYear !== null;
    const invalidDateRange = startDate && endDate && startDate > endDate;
    const archiveDownloadUrl = selectedYear === null
        ? null
        : route('admin.certificates.archive.download', {
            year: selectedYear,
            start_date: startDate || null,
            end_date: endDate || null,
        });

    return (
        <AuthenticatedLayout
            user={auth.user}
            header={
                <div className="flex items-center gap-3">
                    <div className="rounded-xl bg-blue-100 p-2.5 text-blue-700">
                        {isYearView ? <CalendarDaysIcon className="h-6 w-6" /> : <FolderIcon className="h-6 w-6" />}
                    </div>
                    <div>
                        <h2 className="text-xl font-bold tracking-tight text-slate-900 sm:text-2xl">
                            Certificate Archive
                        </h2>
                        <p className="text-sm text-slate-500">
                            {isYearView ? `Issued certificates for ${selectedYear}` : 'Browse certificates by year'}
                        </p>
                    </div>
                </div>
            }
        >
            <Head title={isYearView ? `Certificates · ${selectedYear}` : 'Certificate Archive'} />

            <main className="mx-auto w-full max-w-7xl space-y-6 px-4 pb-10 sm:px-6 lg:px-8">
                <section className="overflow-hidden rounded-2xl bg-gradient-to-br from-slate-950 via-blue-950 to-blue-800 p-6 text-white shadow-lg sm:p-8">
                    <div className="flex flex-col justify-between gap-6 md:flex-row md:items-end">
                        <div className="max-w-2xl">
                            <p className="text-xs font-semibold uppercase tracking-[0.2em] text-blue-200">
                                Official records
                            </p>
                            <h1 className="mt-3 text-2xl font-bold tracking-tight sm:text-3xl">
                                {isYearView ? `${selectedYear} certificate folder` : 'Environmental clearances'}
                            </h1>
                            <p className="mt-2 text-sm leading-6 text-blue-100/80 sm:text-base">
                                {isYearView
                                    ? 'Review, preview, and download every clearance issued during this year.'
                                    : 'A secure, organized library of issued clearances. Open a year folder to browse its certificates.'}
                            </p>
                        </div>
                        {!isYearView && (
                            <div className="flex gap-3">
                                <div className="min-w-32 rounded-xl border border-white/15 bg-white/10 px-4 py-3 backdrop-blur">
                                    <p className="text-xs font-medium text-blue-100">Certificates</p>
                                    <p className="mt-1 text-2xl font-bold">{totalCertificates.toLocaleString()}</p>
                                </div>
                                <div className="min-w-28 rounded-xl border border-white/15 bg-white/10 px-4 py-3 backdrop-blur">
                                    <p className="text-xs font-medium text-blue-100">Year folders</p>
                                    <p className="mt-1 text-2xl font-bold">{years.length.toLocaleString()}</p>
                                </div>
                            </div>
                        )}
                    </div>
                </section>

                <div className="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                    {isYearView ? (
                        <Link
                            href={route('admin.certificates.archive')}
                            className="inline-flex w-fit items-center gap-2 text-sm font-semibold text-slate-600 transition hover:text-blue-700"
                        >
                            <ArrowLeftIcon className="h-4 w-4" />
                            All year folders
                        </Link>
                    ) : (
                        <div>
                            <h3 className="text-lg font-semibold text-slate-900">Browse by year</h3>
                            <p className="mt-1 text-sm text-slate-500">Select a folder to view its certificate records.</p>
                        </div>
                    )}
                    <label className="relative block w-full sm:max-w-sm">
                        <MagnifyingGlassIcon className="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
                        <input
                            type="search"
                            value={search}
                            onChange={(event) => setSearch(event.target.value)}
                            placeholder={isYearView ? 'Search certificates...' : 'Find a year...'}
                            aria-label={isYearView ? 'Search certificates' : 'Find a year'}
                            className="w-full rounded-xl border-slate-200 bg-white py-2.5 pl-10 pr-4 text-sm shadow-sm outline-none transition placeholder:text-slate-400 focus:border-blue-500 focus:ring-4 focus:ring-blue-100"
                        />
                    </label>
                </div>

                {isYearView ? (
                    <section className="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
                        <div className="flex flex-col gap-2 border-b border-slate-100 px-5 py-4 sm:flex-row sm:items-center sm:justify-between sm:px-6">
                            <div>
                                <h3 className="font-semibold text-slate-900">{selectedYear} certificates</h3>
                                <p className="mt-1 text-sm text-slate-500">
                                    {filteredCertificates.length} {filteredCertificates.length === 1 ? 'record' : 'records'}
                                    {search && ` matching “${search}”`}
                                </p>
                            </div>
                            <div className="flex flex-col gap-3 sm:flex-row sm:items-end">
                                <label className="text-xs font-medium text-slate-600">
                                    From
                                    <input
                                        type="date"
                                        value={startDate}
                                        max={endDate || undefined}
                                        onChange={(event) => setStartDate(event.target.value)}
                                        className="mt-1 block rounded-lg border-slate-200 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500"
                                    />
                                </label>
                                <label className="text-xs font-medium text-slate-600">
                                    To
                                    <input
                                        type="date"
                                        value={endDate}
                                        min={startDate || undefined}
                                        onChange={(event) => setEndDate(event.target.value)}
                                        className="mt-1 block rounded-lg border-slate-200 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500"
                                    />
                                </label>
                                <button
                                    type="button"
                                    disabled={dateFilteredCertificates.length === 0 || invalidDateRange}
                                    onClick={() => window.location.assign(archiveDownloadUrl)}
                                    className="inline-flex items-center justify-center gap-2 rounded-lg bg-blue-700 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-blue-800 disabled:cursor-not-allowed disabled:bg-slate-300"
                                >
                                    <ArrowDownTrayIcon className="h-4 w-4" />
                                    Download PDFs ({dateFilteredCertificates.length})
                                </button>
                            </div>
                        </div>
                        {invalidDateRange && (
                            <p className="border-b border-red-100 bg-red-50 px-5 py-2 text-sm text-red-700 sm:px-6">
                                The start date must be on or before the end date.
                            </p>
                        )}
                        {startDate || endDate ? (
                            <div className="border-b border-slate-100 px-5 py-2 text-xs text-slate-500 sm:px-6">
                                <CalendarDaysIcon className="mr-1 inline h-4 w-4" />
                                Filtered by issue date
                                {startDate && ` from ${formatDate(startDate)}`}
                                {endDate && ` through ${formatDate(endDate)}`}
                            </div>
                        ) : null}
                        {filteredCertificates.length === 0 ? (
                            <div className="px-6 py-16 text-center">
                                <DocumentTextIcon className="mx-auto h-10 w-10 text-slate-300" />
                                <p className="mt-3 font-semibold text-slate-900">No matching certificates</p>
                                <p className="mt-1 text-sm text-slate-500">
                                    {search ? 'Try another search term.' : 'There are no certificate records in this folder.'}
                                </p>
                            </div>
                        ) : (
                            <div className="overflow-x-auto">
                                <table className="min-w-full divide-y divide-slate-100">
                                    <thead className="bg-slate-50/80">
                                        <tr className="text-left text-xs font-semibold uppercase tracking-wider text-slate-500">
                                            <th className="px-5 py-3.5 sm:px-6">Certificate</th>
                                            <th className="px-5 py-3.5">Establishment</th>
                                            <th className="px-5 py-3.5">Business type</th>
                                            <th className="px-5 py-3.5">Issued</th>
                                            <th className="px-5 py-3.5">Expires</th>
                                            <th className="px-5 py-3.5 text-right">Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-slate-100">
                                        {filteredCertificates.map((certificate) => (
                                            <tr key={certificate.id} className="text-sm transition hover:bg-slate-50/70">
                                                <td className="whitespace-nowrap px-5 py-4 font-semibold text-slate-900 sm:px-6">
                                                    {certificate.clearance_number}
                                                </td>
                                                <td className="min-w-52 px-5 py-4 text-slate-700">{certificate.establishment_name}</td>
                                                <td className="whitespace-nowrap px-5 py-4 text-slate-600">{certificate.business_type_name}</td>
                                                <td className="whitespace-nowrap px-5 py-4 text-slate-600">{formatDate(certificate.issued_at)}</td>
                                                <td className="whitespace-nowrap px-5 py-4 text-slate-600">{formatDate(certificate.expires_at)}</td>
                                                <td className="whitespace-nowrap px-5 py-4 text-right">
                                                    <div className="inline-flex items-center gap-1">
                                                        <button
                                                            type="button"
                                                            onClick={() => setViewingCertificate(certificate)}
                                                            className="inline-flex items-center gap-1.5 rounded-lg px-2.5 py-2 text-xs font-semibold text-blue-700 transition hover:bg-blue-50"
                                                        >
                                                            <EyeIcon className="h-4 w-4" />
                                                            Preview
                                                        </button>
                                                    </div>
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        )}
                    </section>
                ) : filteredYears.length === 0 ? (
                    <section className="rounded-2xl border border-dashed border-slate-300 bg-white px-6 py-16 text-center">
                        <FolderIcon className="mx-auto h-12 w-12 text-slate-300" />
                        <h3 className="mt-4 font-semibold text-slate-900">
                            {years.length === 0 ? 'No certificate folders yet' : 'No years found'}
                        </h3>
                        <p className="mx-auto mt-1 max-w-md text-sm text-slate-500">
                            {years.length === 0
                                ? 'Year folders will appear automatically after the first clearance certificate is issued.'
                                : 'Try a different year or clear your search.'}
                        </p>
                    </section>
                ) : (
                    <section className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                        {filteredYears.map(({ year, certificate_count: certificateCount }) => (
                            <Link
                                key={year}
                                href={route('admin.certificates.archive.year', year)}
                                className="group relative overflow-hidden rounded-2xl border border-slate-200 bg-white p-5 shadow-sm transition duration-200 hover:-translate-y-0.5 hover:border-blue-200 hover:shadow-lg focus:outline-none focus:ring-4 focus:ring-blue-100"
                            >
                                <div className="absolute inset-x-0 top-0 h-1 bg-gradient-to-r from-blue-500 via-indigo-500 to-cyan-400 opacity-70 transition group-hover:opacity-100" />
                                <div className="flex items-start justify-between">
                                    <div className="relative flex h-16 w-[4.5rem] items-center justify-center rounded-xl bg-amber-50 text-amber-500 transition group-hover:bg-amber-100">
                                        <FolderIcon className="h-12 w-12 fill-current stroke-amber-600/70" />
                                        <span className="absolute bottom-3 text-[10px] font-bold tracking-wide text-amber-950">{year}</span>
                                    </div>
                                    <span className="rounded-full bg-slate-100 px-2.5 py-1 text-xs font-semibold text-slate-600">
                                        {certificateCount} {certificateCount === 1 ? 'certificate' : 'certificates'}
                                    </span>
                                </div>
                                <div className="mt-5 flex items-end justify-between gap-3">
                                    <div>
                                        <p className="text-xs font-medium uppercase tracking-wider text-slate-400">Issue year</p>
                                        <h3 className="mt-1 text-2xl font-bold tracking-tight text-slate-900">{year}</h3>
                                        <p className="mt-1 text-sm text-slate-500">Environmental clearances</p>
                                    </div>
                                    <span className="mb-1 flex h-9 w-9 items-center justify-center rounded-full bg-slate-50 text-slate-400 transition group-hover:bg-blue-600 group-hover:text-white">
                                        <ChevronRightIcon className="h-5 w-5" />
                                    </span>
                                </div>
                            </Link>
                        ))}
                    </section>
                )}

                {!isYearView && years.length > 0 && (
                    <p className="flex items-center justify-center gap-2 pb-2 text-xs text-slate-400">
                        <BuildingOffice2Icon className="h-4 w-4" />
                        Records are organized by certificate issue date.
                    </p>
                )}
            </main>

            {viewingCertificate && (
                <CertificatePreview
                    certificate={viewingCertificate}
                    onClose={() => setViewingCertificate(null)}
                />
            )}
        </AuthenticatedLayout>
    );
}
