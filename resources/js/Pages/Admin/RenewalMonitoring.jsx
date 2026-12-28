import { useMemo, useState } from 'react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, router } from '@inertiajs/react';
import {
    CheckCircleIcon,
    ExclamationCircleIcon,
    MagnifyingGlassIcon,
} from '@heroicons/react/24/outline';

function formatDate(dateString) {
    if (!dateString) return '—';

    return new Date(dateString).toLocaleDateString('en-US', {
        year: 'numeric',
        month: 'short',
        day: 'numeric',
        timeZone: 'Asia/Manila',
    });
}

const requirementStatusLabels = {
    not_started: 'Not started',
    in_progress: 'In progress',
    submitted: 'Submitted',
    approved: 'Approved',
    rejected: 'Rejected',
    not_applicable: 'Not applicable',
};

export default function RenewalMonitoring({ auth, businessTypes = [], summary, filters }) {
    const [year, setYear] = useState(String(filters.year));
    const [search, setSearch] = useState('');
    const [statusFilter, setStatusFilter] = useState('all');
    const searchTerm = search.trim().toLowerCase();

    const filteredBusinessTypes = useMemo(() => businessTypes.map((businessType) => ({
        ...businessType,
        establishments: businessType.establishments.filter((establishment) => {
            const matchesSearch = [
                establishment.name,
                establishment.address,
                establishment.clearance_number,
                ...establishment.requirements.flatMap((requirement) => [
                    requirement.type === 'other' ? requirement.name : requirement.type,
                    requirementStatusLabels[requirement.status],
                ]),
            ].some((value) => value?.toLowerCase().includes(searchTerm));
            const matchesStatus = statusFilter === 'all'
                || establishment.renewal_status_key === statusFilter
                || (statusFilter === 'requirements_ongoing' && establishment.requirements_ongoing);

            return matchesSearch && matchesStatus;
        }),
    })).filter((businessType) => businessType.establishments.length > 0), [
        businessTypes,
        searchTerm,
        statusFilter,
    ]);

    const displayedEstablishments = filteredBusinessTypes.reduce(
        (count, businessType) => count + businessType.establishments.length,
        0,
    );

    const applyYear = (event) => {
        event.preventDefault();
        router.get(route('admin.renewal-monitoring.index'), { year }, {
            preserveState: true,
            preserveScroll: true,
        });
    };

    const manageRenewal = (establishment) => {
        router.post(route('admin.renewal-cases.store'), {
            establishment_id: establishment.id,
            year,
        }, { preserveScroll: true });
    };

    return (
        <AuthenticatedLayout
            user={auth.user}
            header={
                <div>
                    <h2 className="text-xl font-semibold text-slate-900">Renewal Monitoring</h2>
                    <p className="mt-0.5 text-sm text-slate-500">Renewal progress, ECC/CNC requirements, and issued clearances</p>
                </div>
            }
        >
            <Head title="Renewal Monitoring" />

            <main className="w-full min-w-0 max-w-none space-y-6 py-2">
                <section className="flex flex-col justify-between gap-4 rounded-xl border border-slate-200 bg-white p-5 shadow-sm sm:flex-row sm:items-center">
                    <div>
                        <h3 className="font-semibold text-slate-900">Annual renewal overview</h3>
                        <p className="mt-1 text-sm text-slate-500">
                            Requirement progress is tracked separately from whether the annual clearance has been issued.
                        </p>
                    </div>
                    <form onSubmit={applyYear} className="flex items-end gap-2">
                        <label className="text-sm font-medium text-slate-700">
                            Year
                            <input
                                type="number"
                                min="2000"
                                max="2100"
                                value={year}
                                onChange={(event) => setYear(event.target.value)}
                                className="mt-1 block w-28 rounded-lg border-slate-300 text-sm shadow-sm focus:border-blue-600 focus:ring-blue-600"
                            />
                        </label>
                        <button
                            type="submit"
                            className="rounded-lg bg-blue-700 px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-blue-800 focus:outline-none focus:ring-2 focus:ring-blue-600 focus:ring-offset-2"
                        >
                            Apply
                        </button>
                    </form>
                </section>

                <section aria-label={`Renewal summary for ${filters.year}`} className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    <div className="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                        <p className="text-sm font-medium text-slate-500">Active establishments</p>
                        <p className="mt-2 text-3xl font-semibold tracking-tight text-slate-900">{summary.total_establishments}</p>
                    </div>
                    <div className="rounded-xl border border-emerald-200 bg-white p-5 shadow-sm">
                        <p className="flex items-center gap-2 text-sm font-medium text-emerald-700">
                            <CheckCircleIcon className="h-4 w-4" />
                            Renewed in {filters.year}
                        </p>
                        <p className="mt-2 text-3xl font-semibold tracking-tight text-slate-900">{summary.renewed}</p>
                    </div>
                    <div className="rounded-xl border border-amber-200 bg-white p-5 shadow-sm">
                        <p className="flex items-center gap-2 text-sm font-medium text-amber-700">
                            <ExclamationCircleIcon className="h-4 w-4" />
                            Not renewed in {filters.year}
                        </p>
                        <p className="mt-2 text-3xl font-semibold tracking-tight text-slate-900">{summary.not_renewed}</p>
                    </div>
                    <div className="rounded-xl border border-blue-200 bg-white p-5 shadow-sm">
                        <p className="text-sm font-medium text-blue-700">Renewals in progress</p>
                        <p className="mt-2 text-3xl font-semibold tracking-tight text-slate-900">{summary.in_progress}</p>
                    </div>
                    <div className="rounded-xl border border-indigo-200 bg-white p-5 shadow-sm">
                        <p className="text-sm font-medium text-indigo-700">Requirements ongoing</p>
                        <p className="mt-2 text-3xl font-semibold tracking-tight text-slate-900">{summary.requirements_ongoing}</p>
                    </div>
                    <div className="rounded-xl border border-violet-200 bg-white p-5 shadow-sm">
                        <p className="text-sm font-medium text-violet-700">Ready to issue</p>
                        <p className="mt-2 text-3xl font-semibold tracking-tight text-slate-900">{summary.ready_to_issue}</p>
                    </div>
                </section>

                <section className="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
                    <header className="border-b border-slate-200 px-5 py-4">
                        <div className="flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
                            <div>
                                <h3 className="font-semibold text-slate-900">Establishments by business type</h3>
                                <p className="mt-1 text-sm text-slate-500">
                                    Showing {displayedEstablishments} of {summary.total_establishments} establishments
                                </p>
                            </div>
                            <div className="flex flex-col gap-2 sm:flex-row">
                                <label className="relative">
                                    <span className="sr-only">Search establishments and requirements</span>
                                    <MagnifyingGlassIcon className="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
                                    <input
                                        type="search"
                                        value={search}
                                        onChange={(event) => setSearch(event.target.value)}
                                        placeholder="Search establishment or ECC/CNC"
                                        className="w-full rounded-lg border-slate-300 py-2 pl-9 pr-3 text-sm shadow-sm focus:border-blue-600 focus:ring-blue-600 sm:w-64"
                                    />
                                </label>
                                <label>
                                    <span className="sr-only">Filter renewal status</span>
                                    <select
                                        value={statusFilter}
                                        onChange={(event) => setStatusFilter(event.target.value)}
                                        className="w-full rounded-lg border-slate-300 py-2 text-sm shadow-sm focus:border-blue-600 focus:ring-blue-600 sm:w-44"
                                    >
                                        <option value="all">All statuses</option>
                                        <option value="not_started">Not started</option>
                                        <option value="in_progress">In progress</option>
                                        <option value="requirements_ongoing">Requirements ongoing</option>
                                        <option value="ready_to_issue">Ready to issue</option>
                                        <option value="certificate_issued">Certificate issued</option>
                                    </select>
                                </label>
                            </div>
                        </div>
                    </header>

                    {filteredBusinessTypes.length > 0 ? (
                        <>
                        <div className="hidden w-full overflow-x-auto lg:block">
                            <table className="w-full min-w-[1100px] table-fixed divide-y divide-slate-200">
                                <colgroup>
                                    <col className="w-[16%]" />
                                    <col className="w-[22%]" />
                                    <col className="w-[12%]" />
                                    <col className="w-[10%]" />
                                    <col className="w-[15%]" />
                                    <col className="w-[17%]" />
                                    <col className="w-[8%]" />
                                </colgroup>
                                <thead className="bg-slate-50">
                                    <tr>
                                        <th scope="col" className="px-5 py-3 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">Establishment</th>
                                        <th scope="col" className="px-5 py-3 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">Address</th>
                                        <th scope="col" className="px-5 py-3 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">Clearance No.</th>
                                        <th scope="col" className="px-5 py-3 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">Issued</th>
                                        <th scope="col" className="px-5 py-3 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">Renewal</th>
                                        <th scope="col" className="px-5 py-3 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">Requirements</th>
                                        <th scope="col" className="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">Manage</th>
                                    </tr>
                                </thead>
                                {filteredBusinessTypes.map((businessType) => {
                                    const renewedCount = businessType.establishments.filter(
                                        (establishment) => establishment.renewed,
                                    ).length;

                                    return (
                                        <tbody key={businessType.name} className="divide-y divide-slate-100">
                                            <tr className="bg-slate-50">
                                                <th colSpan="7" scope="rowgroup" className="px-5 py-3 text-left">
                                                    <div className="flex flex-wrap items-center justify-between gap-2">
                                                        <div className="flex items-center gap-2 border-l-2 border-blue-600 pl-2">
                                                            <span className="text-xs font-medium uppercase tracking-wide text-slate-500">Business type</span>
                                                            <span className="rounded bg-blue-50 px-2 py-1 text-sm font-semibold text-blue-700">
                                                                {businessType.name}
                                                            </span>
                                                        </div>
                                                        <span className="text-xs font-medium text-slate-500">
                                                            {businessType.establishments.length} total
                                                            <span className="mx-2 text-slate-300">|</span>
                                                            <span className="text-emerald-700">{renewedCount} renewed</span>
                                                            <span className="mx-2 text-slate-300">|</span>
                                                            <span className="text-amber-700">{businessType.establishments.length - renewedCount} not renewed</span>
                                                        </span>
                                                    </div>
                                                </th>
                                            </tr>
                                            {businessType.establishments.map((establishment) => (
                                                <tr key={establishment.id} className="hover:bg-slate-50">
                                                    <td className="px-4 py-3.5 text-sm font-medium text-slate-900">
                                                        <span className="block break-words" title={establishment.name || 'Unnamed establishment'}>
                                                            {establishment.name || 'Unnamed establishment'}
                                                        </span>
                                                    </td>
                                                    <td className="px-4 py-3.5 text-sm text-slate-600">
                                                        <span className="block break-words" title={establishment.address || ''}>
                                                            {establishment.address || '—'}
                                                        </span>
                                                    </td>
                                                    <td className="whitespace-nowrap px-4 py-3.5 text-sm text-slate-600">
                                                        {establishment.clearance_number || '—'}
                                                    </td>
                                                    <td className="whitespace-nowrap px-4 py-3.5 text-sm text-slate-600">
                                                        {formatDate(establishment.certificate_issued_at)}
                                                    </td>
                                                    <td className="whitespace-nowrap px-4 py-3.5">
                                                        <span className={`inline-flex rounded-full px-2.5 py-1 text-xs font-semibold ${
                                                            establishment.renewed
                                                                ? 'bg-emerald-50 text-emerald-700'
                                                                : establishment.renewal_status_key === 'ready_to_issue'
                                                                    ? 'bg-violet-50 text-violet-700'
                                                                    : establishment.renewal_status_key === 'in_progress'
                                                                        ? 'bg-blue-50 text-blue-700'
                                                                        : 'bg-amber-50 text-amber-700'
                                                        }`}>
                                                            {establishment.renewal_status}
                                                        </span>
                                                    </td>
                                                    <td className="px-4 py-3.5 text-xs text-slate-600">
                                                        {establishment.requirements.length > 0 ? (
                                                            <ul className="space-y-1">
                                                                {establishment.requirements.map((requirement) => (
                                                                    <li key={`${requirement.type}-${requirement.name || ''}`}>
                                                                        <span className="font-semibold">{requirement.type === 'other' ? requirement.name : requirement.type}</span>
                                                                        <span>: {requirementStatusLabels[requirement.status]}</span>
                                                                    </li>
                                                                ))}
                                                            </ul>
                                                        ) : (
                                                            <span className="text-slate-400">None tracked</span>
                                                        )}
                                                    </td>
                                                    <td className="px-3 py-3.5">
                                                        <button
                                                            type="button"
                                                            onClick={() => manageRenewal(establishment)}
                                                            className="rounded-lg border border-blue-200 px-2.5 py-1.5 text-xs font-semibold text-blue-700 hover:bg-blue-50"
                                                        >
                                                            {establishment.renewal_case_id ? 'Manage' : 'Start'}
                                                        </button>
                                                    </td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    );
                                })}
                            </table>
                        </div>
                        <div className="divide-y divide-slate-200 lg:hidden">
                            {filteredBusinessTypes.map((businessType) => (
                                <section key={businessType.name} aria-label={businessType.name}>
                                    <div className="flex flex-wrap items-center justify-between gap-2 bg-slate-50 px-4 py-3">
                                        <div className="flex items-center gap-2 border-l-2 border-blue-600 pl-2">
                                            <span className="text-xs font-medium uppercase tracking-wide text-slate-500">Business type</span>
                                            <h4 className="rounded bg-blue-50 px-2 py-1 text-sm font-semibold text-blue-700">{businessType.name}</h4>
                                        </div>
                                        <span className="text-xs text-slate-500">
                                            {businessType.establishments.length} {businessType.establishments.length === 1 ? 'establishment' : 'establishments'}
                                        </span>
                                    </div>
                                    <ul className="divide-y divide-slate-100">
                                        {businessType.establishments.map((establishment) => (
                                            <li key={establishment.id} className="space-y-2 px-4 py-4">
                                                <div className="flex items-start justify-between gap-3">
                                                    <div className="min-w-0">
                                                        <p className="break-words text-sm font-semibold text-slate-900">
                                                            {establishment.name || 'Unnamed establishment'}
                                                        </p>
                                                    </div>
                                                    <span className={`shrink-0 rounded-full px-2.5 py-1 text-xs font-semibold ${
                                                        establishment.renewed
                                                            ? 'bg-emerald-50 text-emerald-700'
                                                            : 'bg-amber-50 text-amber-700'
                                                    }`}>
                                                        {establishment.renewal_status}
                                                    </span>
                                                </div>
                                                <p className="break-words text-sm text-slate-600">{establishment.address || 'No address recorded'}</p>
                                                <div className="flex flex-wrap gap-x-4 gap-y-1 text-xs text-slate-500">
                                                    <span>Clearance: {establishment.clearance_number || '—'}</span>
                                                    <span>Issued: {formatDate(establishment.certificate_issued_at)}</span>
                                                </div>
                                                <p className="text-xs font-semibold text-slate-700">Renewal: {establishment.renewal_status}</p>
                                                <div className="space-y-1 text-xs text-slate-600">
                                                    {establishment.requirements.length > 0
                                                        ? establishment.requirements.map((requirement) => (
                                                            <p key={`${requirement.type}-${requirement.name || ''}`}>
                                                                {requirement.type === 'other' ? requirement.name : requirement.type}
                                                                : {requirementStatusLabels[requirement.status]}
                                                            </p>
                                                        ))
                                                        : <p className="text-slate-400">No requirements tracked</p>}
                                                </div>
                                                <button
                                                    type="button"
                                                    onClick={() => manageRenewal(establishment)}
                                                    className="mt-1 rounded-lg border border-blue-200 px-3 py-2 text-xs font-semibold text-blue-700 hover:bg-blue-50"
                                                >
                                                    {establishment.renewal_case_id ? 'Manage renewal' : 'Start renewal'}
                                                </button>
                                            </li>
                                        ))}
                                    </ul>
                                </section>
                            ))}
                        </div>
                        </>
                    ) : (
                        <div className="px-5 py-14 text-center">
                            <p className="text-sm font-medium text-slate-900">No matching establishments</p>
                            <p className="mt-1 text-sm text-slate-500">Adjust your search or status filter and try again.</p>
                        </div>
                    )}
                </section>
            </main>
        </AuthenticatedLayout>
    );
}
