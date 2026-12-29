import { useState } from 'react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { useNotification } from '@/Components/ValidationSystem';
import {
    ArrowLeftIcon,
    ArrowDownTrayIcon,
    DocumentArrowDownIcon,
    ExclamationTriangleIcon,
    PlusIcon,
} from '@heroicons/react/24/outline';

const statusLabels = {
    not_started: 'Not started',
    in_progress: 'In progress',
    submitted: 'Submitted',
    approved: 'Approved',
    rejected: 'Rejected',
    not_applicable: 'Not applicable',
};

function formatFee(value) {
    if (value === null || value === undefined) return 'Not recorded';

    return new Intl.NumberFormat('en-PH', {
        style: 'currency',
        currency: 'PHP',
    }).format(Number(value));
}

function RequirementEditor({ requirement, statuses }) {
    const form = useForm({
        status: requirement.status,
        due_at: requirement.due_at || '',
        notes: requirement.notes || '',
        document: null,
    });

    const submit = (event) => {
        event.preventDefault();
        form.transform((data) => ({ ...data, _method: 'put' }));
        form.post(route('admin.renewal-requirements.update', requirement.id), {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => form.setData('document', null),
        });
    };

    return (
        <form onSubmit={submit} className="space-y-4 rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
            <div className="flex flex-col justify-between gap-2 sm:flex-row sm:items-start">
                <div>
                    <h3 className="font-semibold text-slate-900">
                        {requirement.type === 'other' ? requirement.name : requirement.type}
                    </h3>
                    <p className="mt-1 text-xs text-slate-500">
                        {requirement.updated_by ? `Last updated by ${requirement.updated_by}` : 'No updates recorded'}
                        {requirement.updated_at ? ` · ${requirement.updated_at}` : ''}
                    </p>
                </div>
                {requirement.is_overdue && (
                    <span className="w-fit rounded-full bg-red-50 px-2.5 py-1 text-xs font-semibold text-red-700">
                        Overdue
                    </span>
                )}
            </div>

            <div className="grid gap-4 sm:grid-cols-2">
                <label className="text-sm font-medium text-slate-700">
                    Status
                    <select
                        value={form.data.status}
                        onChange={(event) => form.setData('status', event.target.value)}
                        className="mt-1 block w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-blue-600 focus:ring-blue-600"
                    >
                        {statuses.map((status) => (
                            <option key={status} value={status}>{statusLabels[status]}</option>
                        ))}
                    </select>
                    {form.errors.status && <span className="mt-1 block text-xs text-red-600">{form.errors.status}</span>}
                </label>

                <label className="text-sm font-medium text-slate-700">
                    Due date
                    <input
                        type="date"
                        value={form.data.due_at}
                        onChange={(event) => form.setData('due_at', event.target.value)}
                        className="mt-1 block w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-blue-600 focus:ring-blue-600"
                    />
                    {form.errors.due_at && <span className="mt-1 block text-xs text-red-600">{form.errors.due_at}</span>}
                </label>
            </div>

            <label className="block text-sm font-medium text-slate-700">
                Notes
                <textarea
                    value={form.data.notes}
                    onChange={(event) => form.setData('notes', event.target.value)}
                    rows="3"
                    maxLength="5000"
                    className="mt-1 block w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-blue-600 focus:ring-blue-600"
                    placeholder="Add follow-up details or explain what is still pending."
                />
                {form.errors.notes && <span className="mt-1 block text-xs text-red-600">{form.errors.notes}</span>}
            </label>

            <div className="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
                <div className="space-y-1">
                    {requirement.document_name && (
                        <a
                            href={route('admin.renewal-requirements.document', requirement.id)}
                            className="inline-flex items-center gap-1 text-sm font-medium text-blue-700 hover:text-blue-900"
                        >
                            <ArrowDownTrayIcon className="h-4 w-4" />
                            {requirement.document_name}
                        </a>
                    )}
                    <label className="block text-xs font-medium text-slate-600">
                        {requirement.document_name ? 'Replace supporting document' : 'Attach supporting document'}
                        <input
                            type="file"
                            accept=".pdf,.doc,.docx,.jpg,.jpeg,.png"
                            onChange={(event) => form.setData('document', event.target.files[0] || null)}
                            className="mt-1 block w-full text-xs text-slate-600 file:mr-3 file:rounded-md file:border-0 file:bg-slate-100 file:px-3 file:py-2 file:text-xs file:font-semibold file:text-slate-700 hover:file:bg-slate-200"
                        />
                    </label>
                    {form.errors.document && <span className="block text-xs text-red-600">{form.errors.document}</span>}
                </div>
                <button
                    type="submit"
                    disabled={form.processing}
                    className="rounded-lg bg-blue-700 px-4 py-2.5 text-sm font-semibold text-white hover:bg-blue-800 disabled:opacity-50"
                >
                    {form.processing ? 'Saving…' : 'Save requirement'}
                </button>
            </div>
        </form>
    );
}

export default function RenewalCase({ auth, renewalCase, requirementStatuses, currentYear }) {
    const [otherName, setOtherName] = useState('');
    const [checkingCertificate, setCheckingCertificate] = useState(false);
    const [issuingCertificate, setIssuingCertificate] = useState(false);
    const [certificateWarning, setCertificateWarning] = useState(null);
    const [certificateFeeModalOpen, setCertificateFeeModalOpen] = useState(false);
    const [certificateFee, setCertificateFee] = useState('');
    const [certificateFeeError, setCertificateFeeError] = useState('');
    const { showSuccess, showError } = useNotification();
    const existingTypes = new Set(
        renewalCase.requirements
            .filter((requirement) => requirement.type !== 'other')
            .map((requirement) => requirement.type),
    );
    const form = useForm({ requirements: [] });

    const addRequirement = (event) => {
        event.preventDefault();
        form.post(route('admin.renewal-cases.requirements.store', renewalCase.id), {
            preserveScroll: true,
            onSuccess: () => {
                form.reset();
                setOtherName('');
            },
        });
    };

    const setRequirementSelected = (type, checked) => {
        const nextRequirements = checked
            ? [
                ...form.data.requirements,
                { type, name: type === 'other' ? otherName : null, status: 'not_started' },
            ]
            : form.data.requirements.filter((requirement) => requirement.type !== type);
        form.setData('requirements', nextRequirements);
    };

    const updateOtherName = (name) => {
        setOtherName(name);
        form.setData('requirements', form.data.requirements.map((requirement) => ({
            ...requirement,
            name: requirement.type === 'other' ? name : requirement.name,
        })));
    };

    const updateRequirementStatus = (type, status) => {
        form.setData('requirements', form.data.requirements.map((requirement) => (
            requirement.type === type ? { ...requirement, status } : requirement
        )));
    };

    const generateClearance = async (fee) => {
        let csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');
        setIssuingCertificate(true);

        try {
            const refreshCsrfToken = async () => {
                const tokenResponse = await fetch('/admin/csrf-token', {
                    credentials: 'same-origin',
                    cache: 'no-store',
                    headers: {
                        Accept: 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                });

                if (!tokenResponse.ok || tokenResponse.redirected) {
                    throw new Error('Your session may have expired. Refresh the page and sign in again before issuing a clearance.');
                }

                const tokenData = await tokenResponse.json();
                if (typeof tokenData.token !== 'string' || tokenData.token === '') {
                    throw new Error('Unable to refresh the security token. Refresh the page and try again.');
                }

                document.querySelector('meta[name="csrf-token"]')?.setAttribute('content', tokenData.token);
                return tokenData.token;
            };
            const requestClearance = (token) => fetch(
                `/admin/establishments/${establishment.id}/clearance-certificates`,
                {
                    method: 'POST',
                    credentials: 'same-origin',
                    body: JSON.stringify({ certificate_fee: fee }),
                    headers: {
                        Accept: 'application/json, application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': token,
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                },
            );

            if (!csrfToken) csrfToken = await refreshCsrfToken();

            let response = await requestClearance(csrfToken);
            if (response.status === 419) {
                csrfToken = await refreshCsrfToken();
                response = await requestClearance(csrfToken);
            }
            if (response.status === 419) {
                throw new Error('The security token is still invalid. Refresh the page and try again.');
            }

            if (!response.ok) {
                const data = await response.json();
                if (data.errors?.certificate_fee?.length) {
                    setCertificateFeeError(data.errors.certificate_fee[0]);
                    return;
                }
                const validationMessages = Object.values(data.errors || {}).flat();
                showError(
                    'Unable to issue clearance',
                    validationMessages.join(' ') || data.message || 'Please try again.',
                );
                return;
            }

            const docx = await response.blob();
            const disposition = response.headers.get('Content-Disposition') || '';
            const filename = disposition.match(/filename="?([^";]+)"?/i)?.[1]
                || 'environmental-clearance.docx';
            const downloadUrl = URL.createObjectURL(docx);
            const downloadLink = document.createElement('a');
            downloadLink.href = downloadUrl;
            downloadLink.download = filename;
            document.body.appendChild(downloadLink);
            downloadLink.click();
            downloadLink.remove();
            window.setTimeout(() => URL.revokeObjectURL(downloadUrl), 1000);

            showSuccess('Clearance issued', `${filename} was generated and saved to certificate history.`);
            setCertificateFeeModalOpen(false);
            setCertificateFee('');
            setCertificateFeeError('');
            router.reload({ only: ['renewalCase'] });
        } catch (error) {
            showError('Error', error.message || 'Failed to generate the environmental clearance.');
        } finally {
            setIssuingCertificate(false);
        }
    };

    const checkAndIssueClearance = async () => {
        setCheckingCertificate(true);

        try {
            const response = await fetch(
                `/admin/establishments/${establishment.id}/clearance-certificates`,
                { headers: { Accept: 'application/json' } },
            );
            const data = await response.json();

            if (!response.ok) {
                throw new Error(data.message || 'Unable to check the establishment certificate history.');
            }

            if (data.has_current_year_certificate) {
                setCertificateWarning(data.current_year);
                return;
            }

            setCertificateFee('');
            setCertificateFeeError('');
            setCertificateFeeModalOpen(true);
        } catch (error) {
            showError('Error', error.message || 'Unable to check the establishment certificate history.');
        } finally {
            setCheckingCertificate(false);
        }
    };

    const establishment = renewalCase.establishment;

    return (
        <AuthenticatedLayout
            user={auth.user}
            header={
                <div>
                    <h2 className="text-xl font-semibold text-slate-900">Renewal Requirements</h2>
                    <p className="mt-0.5 text-sm text-slate-500">
                        {establishment.name} · {renewalCase.year}
                    </p>
                </div>
            }
        >
            <Head title={`Renewal - ${establishment.name}`} />

            <main className="mx-auto w-full max-w-6xl space-y-6 py-2">
                <Link
                    href={route('admin.renewal-monitoring.index', { year: renewalCase.year })}
                    className="inline-flex items-center gap-2 text-sm font-medium text-blue-700 hover:text-blue-900"
                >
                    <ArrowLeftIcon className="h-4 w-4" />
                    Back to Renewal Monitoring
                </Link>

                <section className="flex flex-col justify-between gap-5 rounded-xl border border-slate-200 bg-white p-5 shadow-lg shadow-slate-200/70 sm:flex-row sm:items-center">
                    <div>
                        <p className="text-xs font-semibold uppercase tracking-wide text-slate-500">Establishment</p>
                        <p className="mt-1 font-semibold text-slate-900">{establishment.name}</p>
                        <p className="mt-1 text-sm text-slate-600">{establishment.address || 'No address recorded'}</p>
                        <p className="mt-1 text-sm text-slate-600">{establishment.business_type || 'Uncategorized'}</p>
                    </div>
                    <div>
                        <p className="text-xs font-semibold uppercase tracking-wide text-slate-500">Annual clearance</p>
                        {renewalCase.certificate ? (
                            <>
                                <p className="mt-1 text-sm font-semibold text-emerald-700">
                                    Issued {renewalCase.certificate.clearance_number}
                                </p>
                                <p className="mt-1 text-sm text-slate-600">
                                    Certificate fee: {formatFee(renewalCase.certificate.certificate_fee)}
                                </p>
                            </>
                        ) : (
                            <p className="mt-1 text-sm text-slate-600">
                                Not issued yet. Requirements can be tracked independently of certificate issuance.
                            </p>
                        )}
                    </div>
                    <div className="flex flex-wrap items-center gap-3">
                        {renewalCase.certificate && (
                            <a
                                href={route('admin.clearance-certificates.download', renewalCase.certificate.id)}
                                className="inline-flex items-center gap-2 rounded-lg border border-slate-300 px-3 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                            >
                                <ArrowDownTrayIcon className="h-4 w-4" />
                                Download issued certificate
                            </a>
                        )}
                        {renewalCase.year === currentYear ? (
                            <button
                                type="button"
                                onClick={checkAndIssueClearance}
                                disabled={checkingCertificate || issuingCertificate}
                                className="inline-flex items-center gap-2 rounded-lg bg-indigo-700 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-indigo-800 disabled:cursor-not-allowed disabled:opacity-50"
                            >
                                <DocumentArrowDownIcon className="h-4 w-4" />
                                {checkingCertificate
                                    ? 'Checking...'
                                    : issuingCertificate
                                        ? 'Generating...'
                                        : renewalCase.certificate
                                            ? 'Generate another'
                                            : 'Generate clearance'}
                            </button>
                        ) : (
                            <p className="text-xs text-slate-500">
                                Generation is available for the current year ({currentYear}) only.
                            </p>
                        )}
                    </div>
                </section>

                <section className="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                    <div className="flex items-start gap-3">
                        <div className="rounded-lg bg-blue-50 p-2 text-blue-700">
                            <PlusIcon className="h-5 w-5" />
                        </div>
                        <div>
                            <h3 className="font-semibold text-slate-900">Select renewal requirements</h3>
                            <p className="mt-1 text-sm text-slate-500">Select every applicable item and add them together. New requirements start as not started.</p>
                        </div>
                    </div>

                    <form onSubmit={addRequirement} className="mt-5 space-y-4">
                        <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                            {[
                                { type: 'ECC', label: 'Environmental Compliance Certificate (ECC)' },
                                { type: 'CNC', label: 'Certificate of Non-Coverage (CNC)' },
                                { type: 'other', label: 'Other requirement' },
                            ].map(({ type, label }) => (
                                <div
                                    key={type}
                                    className={`rounded-lg border p-4 text-sm ${
                                        existingTypes.has(type)
                                            ? 'cursor-not-allowed border-slate-200 bg-slate-50 text-slate-400'
                                            : 'cursor-pointer border-slate-200 text-slate-700 hover:border-blue-300 hover:bg-blue-50/50'
                                    }`}
                                >
                                    <label className="flex cursor-pointer items-start gap-3">
                                        <input
                                            type="checkbox"
                                            checked={form.data.requirements.some((requirement) => requirement.type === type)}
                                            disabled={existingTypes.has(type) || form.processing}
                                            onChange={(event) => setRequirementSelected(type, event.target.checked)}
                                            className="mt-0.5 rounded border-slate-300 text-blue-700 focus:ring-blue-600"
                                        />
                                        <span>
                                            <span className="block font-medium">{label}</span>
                                            {existingTypes.has(type) && (
                                                <span className="mt-1 block text-xs">Already added</span>
                                            )}
                                        </span>
                                    </label>
                                    {form.data.requirements.some((requirement) => requirement.type === type) && (
                                        <label className="ml-7 mt-3 block text-xs font-medium text-slate-600">
                                            Requirement status
                                            <select
                                                value={form.data.requirements.find((requirement) => requirement.type === type).status}
                                                onChange={(event) => updateRequirementStatus(type, event.target.value)}
                                                className="mt-1 block w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-blue-600 focus:ring-blue-600"
                                            >
                                                {requirementStatuses.map((status) => (
                                                    <option key={status} value={status}>{statusLabels[status]}</option>
                                                ))}
                                            </select>
                                        </label>
                                    )}
                                </div>
                            ))}
                        </div>

                        {form.data.requirements.some((requirement) => requirement.type === 'other') && (
                            <label className="block max-w-xl text-sm font-medium text-slate-700">
                                Other requirement name
                                <input
                                    type="text"
                                    value={otherName}
                                    onChange={(event) => updateOtherName(event.target.value)}
                                    maxLength="255"
                                    className="mt-1 block w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-blue-600 focus:ring-blue-600"
                                />
                            </label>
                        )}

                        {Object.entries(form.errors).map(([field, message]) => (
                            <p key={field} className="text-sm text-red-600">{message}</p>
                        ))}

                        <button
                            type="submit"
                            disabled={form.processing || form.data.requirements.length === 0}
                            className="rounded-lg bg-blue-700 px-4 py-2.5 text-sm font-semibold text-white hover:bg-blue-800 disabled:cursor-not-allowed disabled:opacity-50"
                        >
                            {form.processing ? 'Adding…' : `Add ${form.data.requirements.length || ''} selected requirement${form.data.requirements.length === 1 ? '' : 's'}`}
                        </button>
                    </form>
                </section>

                <section className="space-y-3">
                    <div>
                        <h3 className="font-semibold text-slate-900">Tracked requirements</h3>
                        <p className="mt-1 text-sm text-slate-500">Update statuses, attach or replace documents, and record follow-up notes.</p>
                    </div>
                    {renewalCase.requirements.length > 0 ? (
                        renewalCase.requirements.map((requirement) => (
                            <RequirementEditor
                                key={requirement.id}
                                requirement={requirement}
                                statuses={requirementStatuses}
                            />
                        ))
                    ) : (
                        <div className="rounded-xl border border-dashed border-slate-300 bg-white px-5 py-10 text-center text-sm text-slate-500">
                            No requirements have been added to this renewal yet.
                        </div>
                    )}
                </section>
            </main>

            {certificateWarning && (
                <div className="fixed inset-0 z-[100] flex items-center justify-center bg-slate-950/60 px-4 py-8">
                    <button
                        type="button"
                        className="fixed inset-0"
                        aria-label="Close certificate warning"
                        onClick={() => setCertificateWarning(null)}
                    />
                    <div
                        role="alertdialog"
                        aria-modal="true"
                        aria-labelledby="renewal-certificate-warning-title"
                        aria-describedby="renewal-certificate-warning-description"
                        className="relative w-full max-w-md rounded-xl bg-white p-6 shadow-2xl"
                    >
                        <div className="flex items-start gap-4">
                            <div className="flex h-11 w-11 shrink-0 items-center justify-center rounded-full bg-amber-100">
                                <ExclamationTriangleIcon className="h-6 w-6 text-amber-600" />
                            </div>
                            <div>
                                <h3 id="renewal-certificate-warning-title" className="text-lg font-semibold text-slate-900">
                                    Current-year certificate already exists
                                </h3>
                                <p id="renewal-certificate-warning-description" className="mt-2 text-sm leading-6 text-slate-600">
                                    This establishment already has a {certificateWarning} certificate. Generate another one?
                                </p>
                            </div>
                        </div>
                        <div className="mt-6 flex justify-end gap-3">
                            <button
                                type="button"
                                onClick={() => setCertificateWarning(null)}
                                className="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                            >
                                Cancel
                            </button>
                            <button
                                type="button"
                                onClick={() => {
                                    setCertificateWarning(null);
                                    setCertificateFee('');
                                    setCertificateFeeError('');
                                    setCertificateFeeModalOpen(true);
                                }}
                                className="rounded-lg bg-amber-600 px-4 py-2 text-sm font-medium text-white hover:bg-amber-700"
                            >
                                Generate another
                            </button>
                        </div>
                    </div>
                </div>
            )}
            {certificateFeeModalOpen && (
                <div className="fixed inset-0 z-[110] flex items-center justify-center bg-slate-950/60 px-4 py-8">
                    <button
                        type="button"
                        className="fixed inset-0"
                        aria-label="Close certificate fee dialog"
                        onClick={() => {
                            if (!issuingCertificate) setCertificateFeeModalOpen(false);
                        }}
                    />
                    <form
                        onSubmit={(event) => {
                            event.preventDefault();
                            generateClearance(certificateFee);
                        }}
                        className="relative w-full max-w-md rounded-xl bg-white p-6 shadow-2xl"
                        role="dialog"
                        aria-modal="true"
                        aria-labelledby="renewal-certificate-fee-title"
                    >
                        <h3 id="renewal-certificate-fee-title" className="text-lg font-semibold text-slate-900">
                            Enter certificate fee
                        </h3>
                        <p className="mt-2 text-sm text-slate-600">{establishment.name}</p>
                        <p className="mt-1 text-xs text-slate-500">
                            Enter the amount in Philippine pesos. It will be saved in certificate history only.
                        </p>
                        <label className="mt-5 block text-sm font-medium text-slate-700">
                            Certificate fee (PHP)
                            <input
                                type="number"
                                min="0"
                                max="99999999.99"
                                step="0.01"
                                required
                                autoFocus
                                value={certificateFee}
                                onChange={(event) => {
                                    setCertificateFee(event.target.value);
                                    setCertificateFeeError('');
                                }}
                                aria-invalid={Boolean(certificateFeeError)}
                                className="mt-1 block w-full rounded-lg border-slate-300 shadow-sm focus:border-indigo-600 focus:ring-indigo-600"
                            />
                        </label>
                        {certificateFeeError && (
                            <p className="mt-2 text-sm text-red-600" role="alert">{certificateFeeError}</p>
                        )}
                        <div className="mt-6 flex justify-end gap-3">
                            <button
                                type="button"
                                disabled={issuingCertificate}
                                onClick={() => setCertificateFeeModalOpen(false)}
                                className="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50 disabled:opacity-50"
                            >
                                Cancel
                            </button>
                            <button
                                type="submit"
                                disabled={issuingCertificate || certificateFee === ''}
                                className="rounded-lg bg-indigo-700 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-800 disabled:opacity-50"
                            >
                                {issuingCertificate ? 'Generating...' : 'Generate certificate'}
                            </button>
                        </div>
                    </form>
                </div>
            )}
        </AuthenticatedLayout>
    );
}
