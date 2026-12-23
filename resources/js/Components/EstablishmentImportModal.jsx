import React, { useState } from 'react';
import { XMarkIcon, ArrowDownTrayIcon, ArrowUpTrayIcon } from '@heroicons/react/24/outline';

export default function EstablishmentImportModal({ isOpen, onClose, onImported }) {
  const [file, setFile] = useState(null);
  const [preview, setPreview] = useState(null);
  const [message, setMessage] = useState('');
  const [processing, setProcessing] = useState(false);

  if (!isOpen) return null;

  const closeModal = () => {
    setFile(null);
    setPreview(null);
    setMessage('');
    onClose();
  };

  const sendFile = async (url) => {
    const formData = new FormData();
    formData.append('file', file);

    const token = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');
    const response = await fetch(url, {
      method: 'POST',
      headers: {
        Accept: 'application/json',
        ...(token ? { 'X-CSRF-TOKEN': token } : {}),
      },
      body: formData,
    });

    return { response, result: await response.json() };
  };

  const handlePreview = async () => {
    if (!file) return;

    setProcessing(true);
    setMessage('');
    setPreview(null);

    try {
      const { response, result } = await sendFile('/admin/establishments/import/preview');
      if (Array.isArray(result.errors)) {
        setPreview(result);
      }
      if (!response.ok && !Array.isArray(result.errors)) {
        const validationMessages = Object.values(result.errors || {}).flat();
        setMessage(validationMessages.join(' ') || result.message || 'Unable to preview this spreadsheet.');
      }
      if (response.ok) {
        setPreview(result);
      }
    } catch (error) {
      setMessage('Unable to reach the server. Please try again.');
    } finally {
      setProcessing(false);
    }
  };

  const handleImport = async () => {
    if (!file || !preview || preview.valid_count === 0 || preview.invalid_count > 0) return;

    setProcessing(true);
    setMessage('');

    try {
      const { response, result } = await sendFile('/admin/establishments/import');
      if (!response.ok) {
        if (typeof result.valid_count === 'number') {
          setPreview(result);
        }
        setMessage(result.message || 'Import failed. Review the spreadsheet and try again.');
        return;
      }

      onImported(result.imported_count);
      closeModal();
    } catch (error) {
      setMessage('Unable to reach the server. Please try again.');
    } finally {
      setProcessing(false);
    }
  };

  const handleFileChange = (event) => {
    setFile(event.target.files?.[0] || null);
    setPreview(null);
    setMessage('');
  };

  return (
    <div className="fixed inset-0 z-50 overflow-y-auto" role="dialog" aria-modal="true" aria-labelledby="establishment-import-title">
      <div className="fixed inset-0 bg-gray-900/50" onClick={closeModal}></div>
      <div className="flex min-h-full items-center justify-center p-4">
        <div className="relative w-full max-w-3xl rounded-xl bg-white shadow-xl">
          <div className="flex items-start justify-between border-b border-gray-200 px-6 py-4">
            <div>
              <h2 id="establishment-import-title" className="text-lg font-semibold text-gray-900">Import Establishments</h2>
              <p className="mt-1 text-sm text-gray-600">Upload a spreadsheet, review the rows, then confirm the import.</p>
            </div>
            <button type="button" onClick={closeModal} className="rounded-md p-1 text-gray-500 hover:bg-gray-100" aria-label="Close import dialog">
              <XMarkIcon className="h-5 w-5" />
            </button>
          </div>

          <div className="space-y-5 px-6 py-5">
            <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
              <p className="text-sm text-gray-600">
                Only Name is required. Other columns can be blank, and completely empty rows are ignored.
                Duplicate name and business-type pairs are skipped. Provided contact numbers must be 11 digits.
              </p>
              <a
                href="/admin/establishments/import/template"
                className="inline-flex shrink-0 items-center justify-center rounded-lg border border-blue-200 px-3 py-2 text-sm font-medium text-blue-700 hover:bg-blue-50"
              >
                <ArrowDownTrayIcon className="mr-2 h-4 w-4" />
                Download template
              </a>
            </div>

            <div>
              <label htmlFor="establishment-import-file" className="mb-1 block text-sm font-medium text-gray-700">Spreadsheet file</label>
              <input
                id="establishment-import-file"
                type="file"
                accept=".xlsx,.xls,.csv"
                onChange={handleFileChange}
                disabled={processing}
                className="block w-full rounded-lg border border-gray-300 text-sm text-gray-700 file:mr-4 file:border-0 file:bg-gray-100 file:px-4 file:py-2 file:text-sm file:font-medium hover:file:bg-gray-200"
              />
              <p className="mt-1 text-xs text-gray-500">Supported: .xlsx, .xls, .csv. Maximum file size: 10 MB.</p>
              <p className="mt-1 text-xs text-gray-500">Formula cells must have a saved result. Recalculate and save the workbook in Excel before uploading.</p>
            </div>

            {message && (
              <div className="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800" role="alert">
                {message}
              </div>
            )}

            {preview && (
              <div className="space-y-4 rounded-lg border border-gray-200 bg-gray-50 p-4">
                <div className="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-5">
                  <Summary label="Rows" value={preview.total_rows} />
                  <Summary label="Ready to import" value={preview.valid_count} />
                  <Summary label="Already exist" value={preview.existing_duplicate_count} />
                  <Summary label="Repeated in file" value={preview.duplicate_count} />
                  <Summary label="Rows with issues" value={preview.invalid_count} />
                </div>

                {preview.preview_rows?.length > 0 && (
                  <div className="overflow-x-auto rounded-lg border border-gray-200 bg-white">
                    <table className="min-w-full divide-y divide-gray-200 text-left text-sm">
                      <thead className="bg-gray-50 text-xs uppercase text-gray-600">
                        <tr>
                          <th className="px-3 py-2">Row</th>
                          <th className="px-3 py-2">Establishment</th>
                          <th className="px-3 py-2">Business Type</th>
                          <th className="px-3 py-2">Barangay</th>
                        </tr>
                      </thead>
                      <tbody className="divide-y divide-gray-100">
                        {preview.preview_rows.map((row) => (
                          <tr key={row.row}>
                            <td className="px-3 py-2 text-gray-500">{row.row}</td>
                            <td className="px-3 py-2 font-medium text-gray-900">{row.name}</td>
                            <td className="px-3 py-2 text-gray-700">{row.business_type}</td>
                            <td className="px-3 py-2 text-gray-700">{row.Barangay || '—'}</td>
                          </tr>
                        ))}
                      </tbody>
                    </table>
                    {preview.valid_count > preview.preview_rows.length && (
                      <p className="px-3 py-2 text-xs text-gray-500">Showing the first {preview.preview_rows.length} valid rows.</p>
                    )}
                  </div>
                )}

                {preview.errors?.length > 0 && (
                  <div className="max-h-48 overflow-y-auto rounded-lg border border-red-200 bg-white">
                    <ul className="divide-y divide-red-100 text-sm">
                      {preview.errors.map((issue, index) => (
                        <li key={`${issue.row}-${issue.field}-${index}`} className="px-3 py-2 text-red-800">
                          Row {issue.row}, {issue.field}: {issue.message}
                        </li>
                      ))}
                    </ul>
                    {preview.error_count > preview.errors.length && (
                      <p className="px-3 py-2 text-xs text-gray-600">Showing the first {preview.errors.length} issues.</p>
                    )}
                  </div>
                )}

                {preview.invalid_count > 0 && (
                  <p className="text-sm font-medium text-amber-800">Fix all listed issues and preview the corrected spreadsheet before importing.</p>
                )}
              </div>
            )}
          </div>

          <div className="flex flex-col-reverse gap-2 border-t border-gray-200 px-6 py-4 sm:flex-row sm:justify-end">
            <button type="button" onClick={closeModal} className="rounded-lg border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50">
              Cancel
            </button>
            <button
              type="button"
              onClick={handlePreview}
              disabled={!file || processing}
              className="inline-flex items-center justify-center rounded-lg bg-blue-600 px-4 py-2 text-sm font-medium text-white hover:bg-blue-700 disabled:cursor-not-allowed disabled:opacity-50"
            >
              <ArrowUpTrayIcon className="mr-2 h-4 w-4" />
              {processing ? 'Please wait...' : 'Preview spreadsheet'}
            </button>
            {preview && (
              <button
                type="button"
                onClick={handleImport}
                disabled={processing || preview.valid_count === 0 || preview.invalid_count > 0}
                className="rounded-lg bg-green-600 px-4 py-2 text-sm font-medium text-white hover:bg-green-700 disabled:cursor-not-allowed disabled:opacity-50"
              >
                Import {preview.valid_count} rows
              </button>
            )}
          </div>
        </div>
      </div>
    </div>
  );
}

function Summary({ label, value }) {
  return (
    <div className="rounded-md bg-white p-3 shadow-sm">
      <p className="text-xs text-gray-500">{label}</p>
      <p className="mt-1 text-lg font-semibold text-gray-900">{value ?? 0}</p>
    </div>
  );
}
