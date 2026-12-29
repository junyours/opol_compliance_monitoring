import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, Link } from '@inertiajs/react';
import {
    ArrowLeftIcon,
    BuildingOfficeIcon,
    DocumentArrowDownIcon,
    DocumentTextIcon,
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

function formatFee(value) {
    if (value === null || value === undefined) return 'Not recorded';

    return new Intl.NumberFormat('en-PH', {
        style: 'currency',
        currency: 'PHP',
    }).format(Number(value));
}

export default function EstablishmentCertificates({ auth, establishment, certificates = [] }) {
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
                                        <th className="px-5 py-3">Fee</th>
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
                                            <td className="whitespace-nowrap px-5 py-4">{formatFee(certificate.certificate_fee)}</td>
                                            <td className="px-5 py-4">
                                                <a
                                                    href={`/admin/clearance-certificates/${certificate.id}/download`}
                                                    className="inline-flex items-center gap-1 font-medium text-blue-700 hover:text-blue-900"
                                                >
                                                    <DocumentArrowDownIcon className="h-4 w-4" />
                                                    Download document
                                                </a>
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}
                </section>
            </div>

        </AuthenticatedLayout>
    );
}
