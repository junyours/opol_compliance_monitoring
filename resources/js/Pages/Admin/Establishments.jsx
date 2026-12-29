import React, { useState } from 'react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, Link, usePage } from '@inertiajs/react';
import { Inertia } from '@inertiajs/inertia';
import EstablishmentModal from '@/Components/EstablishmentModal';
import EstablishmentImportModal from '@/Components/EstablishmentImportModal';
import { useNotification } from '@/Components/ValidationSystem';
import Pagination from '@/Components/Pagination';
import { 
  TrashIcon, 
  PencilSquareIcon, 
  EyeIcon,
  BuildingOfficeIcon,
  PlusIcon,
  ArrowUpTrayIcon,
  MagnifyingGlassIcon,
  EnvelopeIcon,
  XMarkIcon,
  CalendarIcon,
  DocumentArrowDownIcon,
  DocumentTextIcon,
  UserIcon,
  CheckCircleIcon,
  XCircleIcon,
  QuestionMarkCircleIcon,
  ExclamationTriangleIcon
} from '@heroicons/react/24/outline';

export default function Index({
  auth,
  businessTypes = [],
  checklistQuestions = [],
  utilityForms = [],
  clearanceTemplateUploaded = false
}) {
  const { establishments, flash, utilityForms: pageUtilityForms = [] } = usePage().props;
  const availableUtilityForms = utilityForms.length > 0 ? utilityForms : pageUtilityForms;
  const [modalOpen, setModalOpen] = useState(false);
  const [importModalOpen, setImportModalOpen] = useState(false);
  const [templateModalOpen, setTemplateModalOpen] = useState(false);
  const [templateFile, setTemplateFile] = useState(null);
  const [isSavingTemplate, setIsSavingTemplate] = useState(false);
  const [hasCustomTemplate, setHasCustomTemplate] = useState(clearanceTemplateUploaded);
  const [searchTerm, setSearchTerm] = useState('');
  const [exportDateFrom, setExportDateFrom] = useState('');
  const [exportDateTo, setExportDateTo] = useState('');
  const [exportBusinessTypes, setExportBusinessTypes] = useState([]);
  const [exportBusinessTypeSearch, setExportBusinessTypeSearch] = useState('');
  const [exportChecklistQuestionIds, setExportChecklistQuestionIds] = useState(null);
  const [exportChecklistQuestionSearch, setExportChecklistQuestionSearch] = useState('');
  const [exportUtilityIds, setExportUtilityIds] = useState(null);
  const [exportUtilitySearch, setExportUtilitySearch] = useState('');
  const [exportUtilityColumnKeys, setExportUtilityColumnKeys] = useState(null);
  const [exportUtilityColumnSearch, setExportUtilityColumnSearch] = useState('');
  const [isExportingChecklist, setIsExportingChecklist] = useState(false);
  const [isExportingUtilities, setIsExportingUtilities] = useState(false);
  const [editingEstablishment, setEditingEstablishment] = useState(null);
  const [inspectionHistoryModal, setInspectionHistoryModal] = useState(false);
  const [selectedEstablishment, setSelectedEstablishment] = useState(null);
  const [inspectionHistory, setInspectionHistory] = useState([]);
  const [loadingHistory, setLoadingHistory] = useState(false);
  const [penaltiesModal, setPenaltiesModal] = useState(false);
  const [penalties, setPenalties] = useState([]);
  const [loadingPenalties, setLoadingPenalties] = useState(false);
  const [issuingCertificateId, setIssuingCertificateId] = useState(null);
  const [checkingCertificateId, setCheckingCertificateId] = useState(null);
  const [certificateWarning, setCertificateWarning] = useState(null);
  const [certificateFeeTarget, setCertificateFeeTarget] = useState(null);
  const [certificateFee, setCertificateFee] = useState('');
  const [certificateFeeError, setCertificateFeeError] = useState('');
  const [currentPage, setCurrentPage] = useState(1);
  const itemsPerPage = 10;

  const {
    showSuccess,
    showError,
    showLoading,
    hideLoading
  } = useNotification();

  // Enhanced error handling for establishment operations
  const handleEstablishmentError = (errors, operation = 'operation') => {
    console.error(`${operation} errors:`, errors);
    
    // If there are validation errors, show a user-friendly message
    if (errors && typeof errors === 'object') {
      const errorFields = Object.keys(errors);
      if (errorFields.length > 0) {
        // Check for common error types
        if (errors.name) {
          showError('Validation Error', 'Business name is required and must be unique.');
        } else if (errors.email) {
          showError('Validation Error', 'Please provide a valid email address.');
        } else if (errors.type_of_business_id) {
          showError('Validation Error', 'Please select a business type.');
        } else if (errors.proponent) {
          showError('Validation Error', 'Proponent name is required.');
        } else if (errors.address) {
          showError('Validation Error', 'Address is required.');
        } else {
          // Show a general validation error message
          const firstError = errors[errorFields[0]];
          showError('Validation Error', firstError || 'Please check all required fields.');
        }
      }
    } else if (typeof errors === 'string') {
      showError('Error', errors);
    } else {
      showError('Error', `Failed to complete ${operation}. Please try again.`);
    }
  };

  const handleEdit = (establishment) => {
    setEditingEstablishment(establishment);
    setModalOpen(true);
  };

  const handleDeactivate = (id) => {
    showLoading('Deactivating establishment...');
    Inertia.patch(`/admin/establishments/${id}/deactivate`, {}, {
      onSuccess: () => {
        hideLoading();
        showSuccess('Success!', 'Establishment deactivated successfully.');
      },
      onError: (errors) => {
        hideLoading();
        handleEstablishmentError(errors, 'deactivate establishment');
      }
    });
  };

  const handleDelete = (id) => {
    if (confirm('Are you sure you want to permanently delete this establishment? This action cannot be undone.')) {
      showLoading('Deleting establishment...');
      Inertia.delete(`/admin/establishments/${id}`, {}, {
        onSuccess: () => {
          hideLoading();
          showSuccess('Success!', 'Establishment deleted successfully.');
        },
        onError: (errors) => {
          hideLoading();
          handleEstablishmentError(errors, 'delete establishment');
        }
      });
    }
  };

  const handleGenerateCertificate = async (establishment, fee) => {
    let csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');

    setIssuingCertificateId(establishment.id);

    try {
      const refreshCsrfToken = async () => {
        const tokenResponse = await fetch('/admin/csrf-token', {
          credentials: 'same-origin',
          cache: 'no-store',
          headers: {
            'Accept': 'application/json',
            'X-Requested-With': 'XMLHttpRequest'
          }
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
      const requestClearanceDocx = (token) => fetch(`/admin/establishments/${establishment.id}/clearance-certificates`, {
        method: 'POST',
        credentials: 'same-origin',
        body: JSON.stringify({ certificate_fee: fee }),
        headers: {
          'Accept': 'application/json, application/vnd.openxmlformats-officedocument.wordprocessingml.document',
          'Content-Type': 'application/json',
          'X-CSRF-TOKEN': token,
          'X-Requested-With': 'XMLHttpRequest'
        }
      });
      if (!csrfToken) {
        csrfToken = await refreshCsrfToken();
      }

      let response = await requestClearanceDocx(csrfToken);
      if (response.status === 419) {
        csrfToken = await refreshCsrfToken();
        response = await requestClearanceDocx(csrfToken);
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
        showError('Unable to issue clearance', validationMessages.join(' ') || data.message || 'Please try again.');
        return;
      }

      const docx = await response.blob();
      const disposition = response.headers.get('Content-Disposition') || '';
      const filename = disposition.match(/filename="?([^";]+)"?/i)?.[1] || 'environmental-clearance.docx';
      const downloadUrl = URL.createObjectURL(docx);
      const downloadLink = document.createElement('a');
      downloadLink.href = downloadUrl;
      downloadLink.download = filename;
      document.body.appendChild(downloadLink);
      downloadLink.click();
      downloadLink.remove();
      window.setTimeout(() => URL.revokeObjectURL(downloadUrl), 1000);

      showSuccess('Clearance issued', `${filename} was generated and saved to the certificate history.`);
      setCertificateFeeTarget(null);
      setCertificateFee('');
      setCertificateFeeError('');
      Inertia.reload({ only: ['establishments'] });
    } catch (error) {
      showError('Error', error.message || 'Failed to generate the environmental clearance.');
    } finally {
      setIssuingCertificateId(null);
    }
  };

  const handleIssueCertificate = async (establishment) => {
    setCheckingCertificateId(establishment.id);

    try {
      const response = await fetch(`/admin/establishments/${establishment.id}/clearance-certificates`, {
        headers: { 'Accept': 'application/json' }
      });
      const data = await response.json();

      if (!response.ok) {
        throw new Error(data.message || 'Unable to check the establishment certificate history.');
      }

      if (data.has_current_year_certificate) {
        setCertificateWarning({
          establishment,
          year: data.current_year
        });
        return;
      }

      setCertificateFeeTarget(establishment);
      setCertificateFee('');
      setCertificateFeeError('');
    } catch (error) {
      showError('Error', error.message || 'Unable to check the establishment certificate history.');
    } finally {
      setCheckingCertificateId(null);
    }
  };

  const handleTemplateUpload = async (event) => {
    event.preventDefault();
    if (!templateFile) {
      showError('Template required', 'Choose a DOCX template to upload.');
      return;
    }

    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');
    if (!csrfToken) {
      showError('Error', 'Unable to update the template because the security token is missing. Refresh the page and try again.');
      return;
    }

    const formData = new FormData();
    formData.append('template', templateFile);
    setIsSavingTemplate(true);

    try {
      const response = await fetch('/admin/clearance-template', {
        method: 'POST',
        headers: {
          'Accept': 'application/json',
          'X-CSRF-TOKEN': csrfToken,
          'X-Requested-With': 'XMLHttpRequest'
        },
        body: formData
      });
      const data = await response.json();

      if (!response.ok) {
        const messages = Object.values(data.errors || {}).flat();
        throw new Error(messages.join(' ') || data.message || 'Unable to update the clearance template.');
      }

      setHasCustomTemplate(data.using_custom_template);
      setTemplateFile(null);
      showSuccess('Template updated', data.message);
    } catch (error) {
      showError('Template upload failed', error.message || 'Unable to update the clearance template.');
    } finally {
      setIsSavingTemplate(false);
    }
  };

  const handleResetTemplate = async () => {
    if (!window.confirm('Restore the original bundled clearance template?')) {
      return;
    }

    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');
    if (!csrfToken) {
      showError('Error', 'Unable to restore the template because the security token is missing. Refresh the page and try again.');
      return;
    }

    setIsSavingTemplate(true);
    try {
      const response = await fetch('/admin/clearance-template', {
        method: 'DELETE',
        headers: {
          'Accept': 'application/json',
          'X-CSRF-TOKEN': csrfToken,
          'X-Requested-With': 'XMLHttpRequest'
        }
      });
      const data = await response.json();

      if (!response.ok) {
        throw new Error(data.message || 'Unable to restore the bundled clearance template.');
      }

      setHasCustomTemplate(false);
      showSuccess('Template restored', data.message);
    } catch (error) {
      showError('Template reset failed', error.message || 'Unable to restore the bundled clearance template.');
    } finally {
      setIsSavingTemplate(false);
    }
  };

  const handleViewInspectionHistory = async (establishment) => {
    setSelectedEstablishment(establishment);
    setInspectionHistoryModal(true);
    setLoadingHistory(true);
    
    try {
      const response = await fetch(`/admin/establishments/${establishment.id}/inspection-history`);
      const data = await response.json();
      
      if (response.ok) {
        setInspectionHistory(data.inspection_results);
      } else {
        showError('Error', 'Failed to load inspection history.');
      }
    } catch (error) {
      showError('Error', 'Failed to load inspection history.');
    } finally {
      setLoadingHistory(false);
    }
  };

  const handleUpdatePenaltyStatus = async (penaltyId, newStatus) => {
    if (!confirm(`Are you sure you want to mark this penalty as ${newStatus}?`)) {
      return;
    }

    showLoading('Updating penalty status...');
    
    try {
      const response = await fetch(`/admin/penalties/${penaltyId}/status`, {
        method: 'PATCH',
        headers: {
          'Content-Type': 'application/json',
          'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content')
        },
        body: JSON.stringify({ status: newStatus })
      });
      
      if (response.ok) {
        // Update local state
        setPenalties(prevPenalties => 
          prevPenalties.map(penalty => 
            penalty.id === penaltyId 
              ? { ...penalty, status: newStatus }
              : penalty
          )
        );
        showSuccess('Success!', `Penalty marked as ${newStatus}.`);
      } else {
        showError('Error', 'Failed to update penalty status.');
      }
    } catch (error) {
      showError('Error', 'Failed to update penalty status.');
    } finally {
      hideLoading();
    }
  };

  const handleViewPenalties = async (establishment) => {
    setSelectedEstablishment(establishment);
    setPenaltiesModal(true);
    setLoadingPenalties(true);
    
    try {
      const response = await fetch(`/admin/establishments/${establishment.id}/penalties`);
      const data = await response.json();
      
      if (response.ok) {
        // Process penalties to determine offense levels based on penalty_type
        const processedPenalties = (data.penalties || []).map((penalty, index) => {
          let offenseNumber = 1; // default
          let offenseLevel = '1st';
          
          // Determine offense level based on penalty_type enum from database
          if (penalty.penalty_type === 'first_penalty') {
            offenseNumber = 1;
            offenseLevel = '1st';
          } else if (penalty.penalty_type === 'second_penalty') {
            offenseNumber = 2;
            offenseLevel = '2nd';
          } else if (penalty.penalty_type === 'third_penalty') {
            offenseNumber = 3;
            offenseLevel = '3rd';
          } else {
            // Fallback to index if penalty_type is not set
            offenseNumber = index + 1;
            const getOrdinal = (num) => {
              const s = ["th", "st", "nd", "rd"];
              const v = num % 100;
              return num + (s[(v - 20) % 10] || s[v] || s[0]);
            };
            offenseLevel = getOrdinal(offenseNumber);
          }
          
          // Get severity with fallback
          const severity = getSeverity(offenseNumber);
          
          return {
            ...penalty,
            offenseLevel: offenseLevel,
            offenseNumber: offenseNumber,
            severity: severity || { color: 'gray', label: 'Unknown', level: 'Unknown' }
          };
        });
        
        setPenalties(processedPenalties);
      } else {
        showError('Error', 'Failed to load penalties.');
      }
    } catch (error) {
      showError('Error', 'Failed to load penalties.');
    } finally {
      setLoadingPenalties(false);
    }
  };

  const getSeverity = (offenseLevel) => {
    if (!offenseLevel) return { color: 'gray', label: 'Unknown', level: 'Unknown' };
    if (offenseLevel === 1) return { color: 'yellow', label: 'Warning', level: 'Low' };
    if (offenseLevel === 2) return { color: 'orange', label: 'Moderate', level: 'Medium' };
    if (offenseLevel === 3) return { color: 'red', label: 'Severe', level: 'High' };
    return { color: 'purple', label: 'Critical', level: 'Very High' };
  };

  const getStatusBadge = (status) => {
    const statusConfig = {
      'active': { 
        color: 'bg-green-100 text-green-800 border border-green-200', 
        icon: '✓',
        label: 'Active'
      },
      'inactive': { 
        color: 'bg-yellow-100 text-yellow-800 border border-yellow-200', 
        icon: '○',
        label: 'Inactive'
      },
      'suspended': { 
        color: 'bg-red-100 text-red-800 border border-red-200', 
        icon: '✕',
        label: 'Suspended'
      }
    };
    
    const config = statusConfig[status] || statusConfig['inactive'];
    
    return (
      <span className={`inline-flex items-center px-1.5 py-0.5 rounded-full text-xs font-semibold ${config.color} shadow-sm`}>
        <span className="mr-1">{config.icon}</span>
        {config.label}
      </span>
    );
  };

  const getComplianceBadge = (status) => {
    const statusConfig = {
      'compliant': { 
        color: 'bg-green-100 text-green-800 border border-green-200', 
        icon: CheckCircleIcon,
        label: 'Compliant'
      },
      'not_compliant': { 
        color: 'bg-red-100 text-red-800 border border-red-200', 
        icon: XCircleIcon,
        label: 'Not Compliant'
      },
      'pending': { 
        color: 'bg-yellow-100 text-yellow-800 border border-yellow-200', 
        icon: QuestionMarkCircleIcon,
        label: 'Pending'
      }
    };
    
    const config = statusConfig[status] || statusConfig['pending'];
    const Icon = config.icon;
    
    return (
      <span className={`inline-flex items-center px-2 py-1 rounded-full text-xs font-medium ${config.color}`}>
        <Icon className="w-3 h-3 mr-1" />
        {config.label}
      </span>
    );
  };

  const formatDate = (dateString) => {
    if (!dateString) return 'N/A';
    return new Date(dateString).toLocaleDateString('en-US', {
      year: 'numeric',
      month: 'short',
      day: 'numeric',
      hour: '2-digit',
      minute: '2-digit'
    });
  };

  const hasValidExportDateRange = () => {
    if (exportDateFrom && exportDateTo && exportDateFrom > exportDateTo) {
      showError('Invalid date range', 'The start date must be on or before the end date.');
      return false;
    }

    return true;
  };

  const buildExportParams = () => {
    const params = new URLSearchParams();
    if (exportDateFrom) params.set('date_from', exportDateFrom);
    if (exportDateTo) params.set('date_to', exportDateTo);
    if (searchTerm.trim()) params.set('search', searchTerm.trim());
    exportBusinessTypes.forEach((businessTypeId) => params.append('business_types[]', businessTypeId));
    return params;
  };

  const downloadExcelExport = async (url, fallbackFilename, loadingMessage, errorTitle, setExporting) => {
    setExporting(true);
    showLoading(loadingMessage);
    try {
      const response = await fetch(url, {
        headers: { Accept: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet, application/json' }
      });

      if (!response.ok) {
        const data = await response.json();
        const validationMessages = Object.values(data.errors || {}).flat();
        throw new Error(validationMessages.join(' ') || data.message || 'Unable to export the establishment report.');
      }

      const file = await response.blob();
      const disposition = response.headers.get('Content-Disposition') || '';
      const filename = disposition.match(/filename="?([^";]+)"?/i)?.[1] || fallbackFilename;
      const downloadUrl = URL.createObjectURL(file);
      const downloadLink = document.createElement('a');
      downloadLink.href = downloadUrl;
      downloadLink.download = filename;
      document.body.appendChild(downloadLink);
      downloadLink.click();
      downloadLink.remove();
      window.setTimeout(() => URL.revokeObjectURL(downloadUrl), 1000);
    } catch (error) {
      showError(errorTitle, error.message || 'Unable to export the establishment report.');
    } finally {
      hideLoading();
      setExporting(false);
    }
  };

  const handleExportChecklist = async () => {
    if (!hasValidExportDateRange()) return;

    const params = buildExportParams();
    if (exportChecklistQuestionIds !== null) {
      params.set('question_filter_active', '1');
      exportChecklistQuestionIds.forEach((questionId) => params.append('checklist_questions[]', questionId));
    }

    await downloadExcelExport(
      `/admin/establishments/checklist-export?${params.toString()}`,
      'establishment-checklist.xlsx',
      'Preparing checklist Excel export...',
      'Checklist export failed',
      setIsExportingChecklist
    );
  };

  const handleExportUtilities = async () => {
    if (!hasValidExportDateRange()) return;

    const params = buildExportParams();
    if (exportUtilityIds !== null) {
      params.set('utility_filter_active', '1');
      exportUtilityIds.forEach((utilityId) => params.append('utilities[]', utilityId));
    }
    if (exportUtilityColumnKeys !== null) {
      params.set('utility_column_filter_active', '1');
      exportUtilityColumnOptions
        .filter((column) => exportUtilityColumnKeys.includes(column.key))
        .forEach((column) => {
          params.append(
            `utility_columns[${column.utilityId}][${column.columnIndex}][]`,
            column.rowIndex
          );
        });
    }

    await downloadExcelExport(
      `/admin/establishments/utility-export?${params.toString()}`,
      'establishment-utilities.xlsx',
      'Preparing utilities Excel export...',
      'Utilities export failed',
      setIsExportingUtilities
    );
  };

  const filteredEstablishments = establishments.filter(est => 
    est.name?.toLowerCase().includes(searchTerm.toLowerCase()) ||
    est.proponent?.toLowerCase().includes(searchTerm.toLowerCase()) ||
    est.business_type?.name?.toLowerCase().includes(searchTerm.toLowerCase()) ||
    est.Barangay?.toLowerCase().includes(searchTerm.toLowerCase()) ||
    est.email?.toLowerCase().includes(searchTerm.toLowerCase())
  );
  const filteredExportBusinessTypes = businessTypes.filter((businessType) =>
    businessType.name?.toLowerCase().includes(exportBusinessTypeSearch.trim().toLowerCase())
  );
  const filteredExportChecklistQuestions = checklistQuestions.filter((question) =>
    question.question?.toLowerCase().includes(exportChecklistQuestionSearch.trim().toLowerCase())
  );
  const filteredExportUtilities = availableUtilityForms.filter((utility) =>
    utility.form_name?.toLowerCase().includes(exportUtilitySearch.trim().toLowerCase())
  );
  const selectedExportUtilities = (exportUtilityIds === null
    ? availableUtilityForms
    : availableUtilityForms.filter((utility) => exportUtilityIds.includes(String(utility.id))));
  const exportUtilityColumnGroups = selectedExportUtilities
    .map((utility) => ({
      utilityId: String(utility.id),
      utilityName: utility.form_name,
      columns: (utility.columns || [])
        .map((column, columnIndex) => ({
          name: column.name,
          columnIndex,
          fields: (utility.rows || [])
            .map((row, rowIndex) => ({
              key: `${utility.id}:${columnIndex}:${rowIndex}`,
              utilityId: String(utility.id),
              columnIndex,
              rowIndex,
              name: row.name
            }))
            .filter((field) => field.name?.trim())
        }))
        .filter((column) => column.name?.trim() && column.fields.length > 0)
    }))
    .filter((utility) => utility.columns.length > 0);
  const exportUtilityColumnOptions = exportUtilityColumnGroups
    .flatMap((utility) => utility.columns.flatMap((column) => column.fields));
  const filteredExportUtilityColumnGroups = exportUtilityColumnGroups
    .map((utility) => ({
      ...utility,
      columns: utility.columns
        .map((column) => ({
          ...column,
          fields: column.fields.filter((field) =>
            `${utility.utilityName} ${column.name} ${field.name}`
              .toLowerCase()
              .includes(exportUtilityColumnSearch.trim().toLowerCase())
          )
        }))
        .filter((column) => column.fields.length > 0)
    }))
    .filter((utility) => utility.columns.length > 0);

  // Pagination logic
  const totalItems = filteredEstablishments.length;
  const totalPages = Math.ceil(totalItems / itemsPerPage);
  const startIndex = (currentPage - 1) * itemsPerPage;
  const endIndex = startIndex + itemsPerPage;
  const paginatedEstablishments = filteredEstablishments.slice(startIndex, endIndex);

  // Reset to page 1 when search changes
  React.useEffect(() => {
    setCurrentPage(1);
  }, [searchTerm]);

  return (
    <AuthenticatedLayout
      user={auth.user}
      header={
        <div className="flex items-center justify-between">
          <div className="flex items-center space-x-3">
            <div className="p-2 bg-gradient-to-br from-blue-500 to-blue-600 rounded-xl shadow-lg">
              <BuildingOfficeIcon className="w-6 h-6 text-white" />
            </div>
            <div>
              <h2 className="text-2xl font-bold text-gray-900">Establishments</h2>
              <p className="text-sm text-gray-500">Manage business establishments and facilities</p>
            </div>
          </div>
          <div className="flex items-center space-x-3">
            <div className="text-right">
              <p className="text-sm font-medium text-gray-900">{establishments.length}</p>
              <p className="text-xs text-gray-500">Total Establishments</p>
            </div>
          </div>
        </div>
      }
    >
      <Head title="Establishments" />

      <div className="w-full px-4 sm:px-6 lg:px-8 space-y-4">
        {/* Flash Messages */}
        {flash?.success && (
          <div className="mb-6 p-4 bg-gradient-to-r from-green-50 to-emerald-50 dark:from-green-900/20 dark:to-emerald-900/20 border border-green-200 dark:border-green-800 rounded-2xl shadow-lg animate-fade-in">
            <div className="flex items-center">
              <div className="p-2 bg-green-500 rounded-full mr-3 animate-pulse">
                <CheckCircleIcon className="w-5 h-5 text-white" />
              </div>
              <p className="text-green-800 dark:text-green-200 font-medium">{flash.success}</p>
            </div>
          </div>
        )}
        {flash?.error && (
          <div className="mb-6 p-4 bg-gradient-to-r from-red-50 to-pink-50 dark:from-red-900/20 dark:to-pink-900/20 border border-red-200 dark:border-red-800 rounded-2xl shadow-lg animate-fade-in">
            <div className="flex items-center">
              <div className="p-2 bg-red-500 rounded-full mr-3 animate-pulse">
                <ExclamationTriangleIcon className="w-5 h-5 text-white" />
              </div>
              <p className="text-red-800 dark:text-red-200 font-medium">{flash.error}</p>
            </div>
          </div>
        )}

        {/* Stats Cards */}
        <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
          <div className="bg-white rounded-lg shadow-sm hover:shadow-md transition-all duration-300 border border-gray-100 overflow-hidden group">
            <div className="p-4">
              <div className="flex items-center">
                <div className="p-2 bg-gradient-to-br from-blue-500 to-blue-600 rounded-lg shadow-sm group-hover:scale-105 transition-transform duration-300">
                  <BuildingOfficeIcon className="w-5 h-5 text-white" />
                </div>
                <div className="ml-3 flex-1">
                  <p className="text-xs font-medium text-gray-600">Total</p>
                  <p className="text-xl font-bold text-gray-900">{establishments.length}</p>
                </div>
              </div>
            </div>
            <div className="h-1 bg-gradient-to-r from-blue-500 to-blue-600"></div>
          </div>

          <div className="bg-white rounded-lg shadow-sm hover:shadow-md transition-all duration-300 border border-gray-100 overflow-hidden group">
            <div className="p-4">
              <div className="flex items-center">
                <div className="p-2 bg-gradient-to-br from-green-500 to-green-600 rounded-lg shadow-sm group-hover:scale-105 transition-transform duration-300">
                  <span className="text-white font-bold text-sm">✓</span>
                </div>
                <div className="ml-3 flex-1">
                  <p className="text-xs font-medium text-gray-600">Active</p>
                  <p className="text-xl font-bold text-gray-900">{establishments.filter(e => e.status === 'active').length}</p>
                </div>
              </div>
            </div>
            <div className="h-1 bg-gradient-to-r from-green-500 to-green-600"></div>
          </div>

          <div className="bg-white rounded-lg shadow-sm hover:shadow-md transition-all duration-300 border border-gray-100 overflow-hidden group">
            <div className="p-4">
              <div className="flex items-center">
                <div className="p-2 bg-gradient-to-br from-yellow-500 to-yellow-600 rounded-lg shadow-sm group-hover:scale-105 transition-transform duration-300">
                  <span className="text-white font-bold text-sm">○</span>
                </div>
                <div className="ml-3 flex-1">
                  <p className="text-xs font-medium text-gray-600">Inactive</p>
                  <p className="text-xl font-bold text-gray-900">{establishments.filter(e => e.status === 'inactive').length}</p>
                </div>
              </div>
            </div>
            <div className="h-1 bg-gradient-to-r from-yellow-500 to-yellow-600"></div>
          </div>

          <div className="bg-white rounded-lg shadow-sm hover:shadow-md transition-all duration-300 border border-gray-100 overflow-hidden group">
            <div className="p-4">
              <div className="flex items-center">
                <div className="p-2 bg-gradient-to-br from-red-500 to-red-600 rounded-lg shadow-sm group-hover:scale-105 transition-transform duration-300">
                  <span className="text-white font-bold text-sm">✕</span>
                </div>
                <div className="ml-3 flex-1">
                  <p className="text-xs font-medium text-gray-600">Suspended</p>
                  <p className="text-xl font-bold text-gray-900">{establishments.filter(e => e.status === 'suspended').length}</p>
                </div>
              </div>
            </div>
            <div className="h-1 bg-gradient-to-r from-red-500 to-red-600"></div>
          </div>
        </div>

        {/* Search and Actions Bar */}
        <div className="bg-white rounded-lg shadow-sm border border-gray-100 p-4">
          <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
            <div className="flex-1 max-w-md">
              <div className="relative">
                <MagnifyingGlassIcon className="absolute left-3 top-1/2 transform -translate-y-1/2 w-4 h-4 text-gray-400" />
                <input
                  type="text"
                  placeholder="Search by name, proponent, type, barangay, or email..."
                  value={searchTerm}
                  onChange={(e) => setSearchTerm(e.target.value)}
                  className="w-full pl-10 pr-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 text-sm"
                />
              </div>
            </div>
            <div className="flex flex-col gap-2 sm:flex-row">
              <button
                onClick={() => setTemplateModalOpen(true)}
                className="inline-flex items-center justify-center rounded-lg border border-indigo-200 px-4 py-2 text-sm text-indigo-700 transition-all duration-200 hover:bg-indigo-50"
              >
                <DocumentTextIcon className="mr-2 h-4 w-4" />
                Certificate Template
              </button>
              <button
                onClick={() => setImportModalOpen(true)}
                className="inline-flex items-center justify-center rounded-lg border border-blue-200 px-4 py-2 text-sm text-blue-700 transition-all duration-200 hover:bg-blue-50"
              >
                <ArrowUpTrayIcon className="mr-2 h-4 w-4" />
                Import Excel
              </button>
              <button
                onClick={() => setModalOpen(true)}
                className="inline-flex items-center justify-center rounded-lg bg-gradient-to-r from-blue-600 to-blue-700 px-4 py-2 text-sm text-white shadow-sm transition-all duration-200 hover:from-blue-700 hover:to-blue-800 hover:shadow-md"
              >
                <PlusIcon className="mr-2 h-4 w-4" />
                Add New
              </button>
            </div>
          </div>
          <div className="mt-4 border-t border-gray-100 pt-4">
            <div className="rounded-xl border border-slate-200 bg-slate-50/70 p-4">
              <div className="mb-4 flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
                <div>
                  <h3 className="text-sm font-semibold text-slate-800">Export reports</h3>
                  <p className="mt-0.5 text-xs text-slate-500">
                    Choose filters, then export a checklist or utility report.
                  </p>
                </div>
                <div className="grid grid-cols-1 gap-2 sm:grid-cols-2 lg:flex lg:shrink-0">
                  <button
                    type="button"
                    onClick={handleExportChecklist}
                    disabled={isExportingChecklist || isExportingUtilities}
                    className="inline-flex min-h-11 items-center justify-center whitespace-nowrap rounded-lg bg-green-700 px-4 py-2 text-sm font-medium text-white transition-colors hover:bg-green-800 disabled:cursor-not-allowed disabled:opacity-60 lg:min-w-48"
                  >
                    <DocumentArrowDownIcon className="mr-2 h-4 w-4 shrink-0" />
                    {isExportingChecklist ? 'Exporting...' : 'Export Checklist Excel'}
                  </button>
                  <button
                    type="button"
                    onClick={handleExportUtilities}
                    disabled={isExportingChecklist || isExportingUtilities}
                    className="inline-flex min-h-11 items-center justify-center whitespace-nowrap rounded-lg bg-blue-700 px-4 py-2 text-sm font-medium text-white transition-colors hover:bg-blue-800 disabled:cursor-not-allowed disabled:opacity-60 lg:min-w-48"
                  >
                    <DocumentArrowDownIcon className="mr-2 h-4 w-4 shrink-0" />
                    {isExportingUtilities ? 'Exporting...' : 'Export Utilities Excel'}
                  </button>
                </div>
              </div>
              <div className="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3 2xl:grid-cols-6">
              <label className="flex min-w-0 flex-col gap-1 text-xs font-medium text-gray-600">
                Inspection date from
                <input
                  type="date"
                  value={exportDateFrom}
                  onChange={(e) => setExportDateFrom(e.target.value)}
                  className="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm text-gray-900"
                />
              </label>
              <label className="flex min-w-0 flex-col gap-1 text-xs font-medium text-gray-600">
                Inspection date to
                <input
                  type="date"
                  value={exportDateTo}
                  onChange={(e) => setExportDateTo(e.target.value)}
                  className="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm text-gray-900"
                />
              </label>
              <details className="relative min-w-0">
                <summary className="flex min-h-10 w-full cursor-pointer items-center justify-between gap-2 rounded-lg border border-gray-300 bg-white px-3 py-2 text-left text-sm text-gray-700 hover:border-blue-300 hover:bg-blue-50/40">
                  Type of Business{exportBusinessTypes.length ? ` (${exportBusinessTypes.length} selected)` : ' (all)'}
                </summary>
                <div className="absolute z-20 mt-1 w-72 rounded-lg border border-gray-200 bg-white p-3 shadow-lg">
                  <div className="relative mb-2">
                    <MagnifyingGlassIcon className="pointer-events-none absolute left-2.5 top-1/2 h-4 w-4 -translate-y-1/2 text-gray-400" />
                    <input
                      type="search"
                      value={exportBusinessTypeSearch}
                      onChange={(e) => setExportBusinessTypeSearch(e.target.value)}
                      placeholder="Search business types..."
                      aria-label="Search business types"
                      className="w-full rounded-md border border-gray-300 py-2 pl-8 pr-3 text-sm focus:border-blue-500 focus:outline-none focus:ring-1 focus:ring-blue-500"
                    />
                  </div>
                  <div className="max-h-48 overflow-y-auto">
                    {filteredExportBusinessTypes.map((businessType) => {
                      const businessTypeId = String(businessType.id);
                      return (
                        <label key={businessType.id} className="flex items-center gap-2 py-1 text-sm text-gray-700">
                          <input
                            type="checkbox"
                            checked={exportBusinessTypes.includes(businessTypeId)}
                            onChange={(e) => setExportBusinessTypes((current) => (
                              e.target.checked
                                ? [...current, businessTypeId]
                                : current.filter((id) => id !== businessTypeId)
                            ))}
                            className="rounded border-gray-300 text-blue-600 focus:ring-blue-500"
                          />
                          {businessType.name}
                        </label>
                      );
                    })}
                    {businessTypes.length === 0 && (
                      <p className="py-2 text-sm text-gray-500">No business types available.</p>
                    )}
                    {businessTypes.length > 0 && filteredExportBusinessTypes.length === 0 && (
                      <p className="py-2 text-sm text-gray-500">No matching business types found.</p>
                    )}
                  </div>
                </div>
              </details>
              <details className="relative min-w-0">
                <summary className="flex min-h-10 w-full cursor-pointer items-center justify-between gap-2 rounded-lg border border-gray-300 bg-white px-3 py-2 text-left text-sm text-gray-700 hover:border-blue-300 hover:bg-blue-50/40">
                  Checklist Questions{exportChecklistQuestionIds === null
                    ? ' (all)'
                    : ` (${exportChecklistQuestionIds.length} selected)`}
                </summary>
                <div className="absolute z-20 mt-1 w-80 rounded-lg border border-gray-200 bg-white p-3 shadow-lg">
                  <div className="mb-2 flex items-center justify-between gap-2">
                    <button
                      type="button"
                      onClick={() => setExportChecklistQuestionIds(null)}
                      className="text-xs font-medium text-blue-700 hover:text-blue-900"
                    >
                      All questions
                    </button>
                    <button
                      type="button"
                      onClick={() => setExportChecklistQuestionIds([])}
                      className="text-xs font-medium text-gray-600 hover:text-gray-900"
                    >
                      Clear selection
                    </button>
                  </div>
                  <p className="mb-2 text-xs text-gray-500">
                    Select specific questions to export only those checklist columns.
                  </p>
                  <div className="relative mb-2">
                    <MagnifyingGlassIcon className="pointer-events-none absolute left-2.5 top-1/2 h-4 w-4 -translate-y-1/2 text-gray-400" />
                    <input
                      type="search"
                      value={exportChecklistQuestionSearch}
                      onChange={(e) => setExportChecklistQuestionSearch(e.target.value)}
                      placeholder="Search checklist questions..."
                      aria-label="Search checklist questions"
                      className="w-full rounded-md border border-gray-300 py-2 pl-8 pr-3 text-sm focus:border-blue-500 focus:outline-none focus:ring-1 focus:ring-blue-500"
                    />
                  </div>
                  <div className="max-h-48 overflow-y-auto">
                    {filteredExportChecklistQuestions.map((question) => {
                      const questionId = String(question.id);
                      return (
                        <label key={question.id} className="flex items-start gap-2 py-1 text-sm text-gray-700">
                          <input
                            type="checkbox"
                            checked={exportChecklistQuestionIds?.includes(questionId) || false}
                            onChange={(e) => setExportChecklistQuestionIds((current) => {
                              const selected = current || [];
                              return e.target.checked
                                ? [...selected, questionId]
                                : selected.filter((id) => id !== questionId);
                            })}
                            className="mt-0.5 rounded border-gray-300 text-blue-600 focus:ring-blue-500"
                          />
                          <span>{question.question}</span>
                        </label>
                      );
                    })}
                    {checklistQuestions.length === 0 && (
                      <p className="py-2 text-sm text-gray-500">No checklist questions available.</p>
                    )}
                    {checklistQuestions.length > 0 && filteredExportChecklistQuestions.length === 0 && (
                      <p className="py-2 text-sm text-gray-500">No matching questions found.</p>
                    )}
                  </div>
                </div>
              </details>
              <details className="relative min-w-0">
                <summary className="flex min-h-10 w-full cursor-pointer items-center justify-between gap-2 rounded-lg border border-gray-300 bg-white px-3 py-2 text-left text-sm text-gray-700 hover:border-blue-300 hover:bg-blue-50/40">
                  Utilities{exportUtilityIds === null ? ' (all)' : ` (${exportUtilityIds.length} selected)`}
                </summary>
                <div className="absolute z-20 mt-1 w-80 rounded-lg border border-gray-200 bg-white p-3 shadow-lg">
                  <div className="mb-2 flex items-center justify-between gap-2">
                    <button
                      type="button"
                      onClick={() => {
                        setExportUtilityIds(null);
                        setExportUtilityColumnKeys(null);
                      }}
                      className="text-xs font-medium text-blue-700 hover:text-blue-900"
                    >
                      All utilities
                    </button>
                    <button
                      type="button"
                      onClick={() => {
                        setExportUtilityIds([]);
                        setExportUtilityColumnKeys([]);
                      }}
                      className="text-xs font-medium text-gray-600 hover:text-gray-900"
                    >
                      Clear selection
                    </button>
                  </div>
                  <p className="mb-2 text-xs text-gray-500">
                    Select specific utility forms to export only those utility columns.
                  </p>
                  <div className="relative mb-2">
                    <MagnifyingGlassIcon className="pointer-events-none absolute left-2.5 top-1/2 h-4 w-4 -translate-y-1/2 text-gray-400" />
                    <input
                      type="search"
                      value={exportUtilitySearch}
                      onChange={(e) => setExportUtilitySearch(e.target.value)}
                      placeholder="Search utilities..."
                      aria-label="Search utilities"
                      className="w-full rounded-md border border-gray-300 py-2 pl-8 pr-3 text-sm focus:border-blue-500 focus:outline-none focus:ring-1 focus:ring-blue-500"
                    />
                  </div>
                  <div className="max-h-48 overflow-y-auto">
                    {filteredExportUtilities.map((utility) => {
                      const utilityId = String(utility.id);
                      return (
                        <label key={utility.id} className="flex items-start gap-2 py-1 text-sm text-gray-700">
                          <input
                            type="checkbox"
                            checked={exportUtilityIds === null || exportUtilityIds.includes(utilityId)}
                            onChange={(e) => {
                              setExportUtilityIds((current) => {
                                const selected = current === null
                                  ? availableUtilityForms.map((item) => String(item.id))
                                  : current;
                                return e.target.checked
                                  ? [...selected, utilityId]
                                  : selected.filter((id) => id !== utilityId);
                              });
                              setExportUtilityColumnKeys(null);
                            }}
                            className="mt-0.5 rounded border-gray-300 text-blue-600 focus:ring-blue-500"
                          />
                          <span>{utility.form_name}</span>
                        </label>
                      );
                    })}
                    {availableUtilityForms.length === 0 && (
                      <p className="py-2 text-sm text-gray-500">No utility forms available.</p>
                    )}
                    {availableUtilityForms.length > 0 && filteredExportUtilities.length === 0 && (
                      <p className="py-2 text-sm text-gray-500">No matching utilities found.</p>
                    )}
                  </div>
                </div>
              </details>
              <details className="relative min-w-0">
                <summary className="flex min-h-10 w-full cursor-pointer items-center justify-between gap-2 rounded-lg border border-gray-300 bg-white px-3 py-2 text-left text-sm text-gray-700 hover:border-blue-300 hover:bg-blue-50/40">
                  Utility columns{exportUtilityColumnKeys === null ? ' (all)' : ` (${exportUtilityColumnKeys.length} selected)`}
                </summary>
                <div className="absolute z-20 mt-1 w-80 rounded-lg border border-gray-200 bg-white p-3 shadow-lg">
                  <div className="mb-2 flex items-center justify-between gap-2">
                    <button
                      type="button"
                      onClick={() => setExportUtilityColumnKeys(null)}
                      className="text-xs font-medium text-blue-700 hover:text-blue-900"
                    >
                      All columns
                    </button>
                    <button
                      type="button"
                      onClick={() => setExportUtilityColumnKeys([])}
                      className="text-xs font-medium text-gray-600 hover:text-gray-900"
                    >
                      Clear selection
                    </button>
                  </div>
                  <p className="mb-2 text-xs text-gray-500">
                    Select a utility column or individual fields within it.
                  </p>
                  <div className="relative mb-2">
                    <MagnifyingGlassIcon className="pointer-events-none absolute left-2.5 top-1/2 h-4 w-4 -translate-y-1/2 text-gray-400" />
                    <input
                      type="search"
                      value={exportUtilityColumnSearch}
                      onChange={(e) => setExportUtilityColumnSearch(e.target.value)}
                      placeholder="Search utility columns..."
                      aria-label="Search utility columns"
                      className="w-full rounded-md border border-gray-300 py-2 pl-8 pr-3 text-sm focus:border-blue-500 focus:outline-none focus:ring-1 focus:ring-blue-500"
                    />
                  </div>
                  <div className="max-h-48 overflow-y-auto">
                    {filteredExportUtilityColumnGroups.map((utility) => (
                      <div key={utility.utilityId} className="border-b border-gray-100 py-1 last:border-0">
                        <p className="py-1 text-xs font-bold uppercase text-gray-500">{utility.utilityName}</p>
                        {utility.columns.map((column) => {
                          const fieldKeys = column.fields.map((field) => field.key);
                          const allFieldsSelected = exportUtilityColumnKeys === null
                            || fieldKeys.every((key) => exportUtilityColumnKeys.includes(key));

                          return (
                            <div key={`${utility.utilityId}:${column.columnIndex}`} className="py-1">
                              <label className="flex items-start gap-2 text-sm font-medium text-gray-700">
                                <input
                                  type="checkbox"
                                  checked={allFieldsSelected}
                                  onChange={(e) => {
                                    const checked = e.target.checked;
                                    setExportUtilityColumnKeys((current) => {
                                      const selected = current === null
                                        ? exportUtilityColumnOptions.map((item) => item.key)
                                        : current;
                                      return checked
                                        ? [...new Set([...selected, ...fieldKeys])]
                                        : selected.filter((key) => !fieldKeys.includes(key));
                                    });
                                  }}
                                  className="mt-0.5 rounded border-gray-300 text-blue-600 focus:ring-blue-500"
                                />
                                <span>{utility.utilityName} - {column.name}</span>
                              </label>
                              {column.fields.map((field) => (
                                <label key={field.key} className="ml-6 flex items-start gap-2 py-1 text-sm text-gray-600">
                                  <input
                                    type="checkbox"
                                    checked={exportUtilityColumnKeys === null || exportUtilityColumnKeys.includes(field.key)}
                                    onChange={(e) => {
                                      const checked = e.target.checked;
                                      setExportUtilityColumnKeys((current) => {
                                        const selected = current === null
                                          ? exportUtilityColumnOptions.map((item) => item.key)
                                          : current;
                                        return checked
                                          ? [...selected, field.key]
                                          : selected.filter((key) => key !== field.key);
                                      });
                                    }}
                                    className="mt-0.5 rounded border-gray-300 text-blue-600 focus:ring-blue-500"
                                  />
                                  <span>{field.name}</span>
                                </label>
                              ))}
                            </div>
                          );
                        })}
                      </div>
                    ))}
                    {exportUtilityColumnOptions.length === 0 && (
                      <p className="py-2 text-sm text-gray-500">
                        {exportUtilityIds?.length === 0
                          ? 'Select at least one utility form first.'
                          : 'No utility columns or fields available.'}
                      </p>
                    )}
                    {exportUtilityColumnOptions.length > 0 && filteredExportUtilityColumnGroups.length === 0 && (
                      <p className="py-2 text-sm text-gray-500">No matching utility columns or fields found.</p>
                    )}
                  </div>
                </div>
              </details>
              </div>
            </div>
          </div>
        </div>

        <EstablishmentImportModal
          isOpen={importModalOpen}
          onClose={() => setImportModalOpen(false)}
          onImported={(count) => {
            showSuccess('Import complete', `${count} establishments imported successfully.`);
            Inertia.reload({ only: ['establishments'] });
          }}
        />

        {certificateWarning && (
          <div className="fixed inset-0 z-[60] flex items-center justify-center bg-gray-900/60 px-4 py-8">
            <button
              type="button"
              className="fixed inset-0"
              aria-label="Close certificate warning"
              onClick={() => setCertificateWarning(null)}
            />
            <div
              className="relative w-full max-w-md rounded-xl bg-white p-6 shadow-2xl"
              role="alertdialog"
              aria-modal="true"
              aria-labelledby="certificate-warning-title"
              aria-describedby="certificate-warning-description"
            >
              <div className="flex items-start gap-4">
                <div className="flex h-11 w-11 shrink-0 items-center justify-center rounded-full bg-amber-100">
                  <ExclamationTriangleIcon className="h-6 w-6 text-amber-600" />
                </div>
                <div>
                  <h3 id="certificate-warning-title" className="text-lg font-semibold text-gray-900">
                    Current-year certificate already exists
                  </h3>
                  <p id="certificate-warning-description" className="mt-2 text-sm leading-6 text-gray-600">
                    This establishment has a {certificateWarning.year} certificate. Do you want to proceed and generate another one?
                  </p>
                </div>
              </div>
              <div className="mt-6 flex justify-end gap-3">
                <button
                  type="button"
                  onClick={() => setCertificateWarning(null)}
                  className="rounded-lg border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50"
                >
                  No, cancel
                </button>
                <button
                  type="button"
                  onClick={() => {
                    const establishment = certificateWarning.establishment;
                    setCertificateWarning(null);
                    setCertificateFeeTarget(establishment);
                    setCertificateFee('');
                    setCertificateFeeError('');
                  }}
                  className="rounded-lg bg-amber-600 px-4 py-2 text-sm font-medium text-white hover:bg-amber-700"
                >
                  Yes, proceed
                </button>
              </div>
            </div>
          </div>
        )}

        {certificateFeeTarget && (
          <div className="fixed inset-0 z-[70] flex items-center justify-center bg-gray-900/60 px-4 py-8">
            <button
              type="button"
              className="fixed inset-0"
              aria-label="Close certificate fee dialog"
              onClick={() => {
                if (issuingCertificateId !== certificateFeeTarget.id) setCertificateFeeTarget(null);
              }}
            />
            <form
              onSubmit={(event) => {
                event.preventDefault();
                handleGenerateCertificate(certificateFeeTarget, certificateFee);
              }}
              className="relative w-full max-w-md rounded-xl bg-white p-6 shadow-2xl"
              role="dialog"
              aria-modal="true"
              aria-labelledby="certificate-fee-title"
            >
              <h3 id="certificate-fee-title" className="text-lg font-semibold text-gray-900">
                Enter certificate fee
              </h3>
              <p className="mt-2 text-sm text-gray-600">{certificateFeeTarget.name}</p>
              <p className="mt-1 text-xs text-gray-500">
                Enter the amount in Philippine pesos. It will be saved in certificate history only.
              </p>
              <label className="mt-5 block text-sm font-medium text-gray-700">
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
                  className="mt-1 block w-full rounded-lg border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                />
              </label>
              {certificateFeeError && (
                <p className="mt-2 text-sm text-red-600" role="alert">{certificateFeeError}</p>
              )}
              <div className="mt-6 flex justify-end gap-3">
                <button
                  type="button"
                  disabled={issuingCertificateId === certificateFeeTarget.id}
                  onClick={() => setCertificateFeeTarget(null)}
                  className="rounded-lg border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50 disabled:opacity-50"
                >
                  Cancel
                </button>
                <button
                  type="submit"
                  disabled={issuingCertificateId === certificateFeeTarget.id || certificateFee === ''}
                  className="rounded-lg bg-indigo-600 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-700 disabled:opacity-50"
                >
                  {issuingCertificateId === certificateFeeTarget.id ? 'Generating...' : 'Generate certificate'}
                </button>
              </div>
            </form>
          </div>
        )}

        {templateModalOpen && (
          <div className="fixed inset-0 z-50 overflow-y-auto">
            <div className="flex min-h-screen items-center justify-center px-4 py-8">
              <button
                type="button"
                className="fixed inset-0 bg-gray-900/50"
                aria-label="Close template settings"
                onClick={() => setTemplateModalOpen(false)}
              />
              <div className="relative w-full max-w-xl rounded-xl bg-white p-6 shadow-2xl">
                <div className="mb-4 flex items-start justify-between">
                  <div>
                    <h3 className="text-lg font-semibold text-gray-900">Clearance Certificate Template</h3>
                    <p className="mt-1 text-sm text-gray-600">
                      Active template: {hasCustomTemplate ? 'Uploaded custom DOCX' : 'Bundled default DOCX'}
                    </p>
                  </div>
                  <button
                    type="button"
                    onClick={() => setTemplateModalOpen(false)}
                    className="text-gray-500 hover:text-gray-700"
                    aria-label="Close"
                  >
                    <XMarkIcon className="h-5 w-5" />
                  </button>
                </div>

                <p className="mb-3 text-sm text-gray-700">
                  Upload a DOCX based on your certificate design. Keep all of these exact placeholders in the document;
                  they are filled with establishment and renewal details when a certificate is generated.
                </p>
                <p className="mb-3 text-xs text-gray-500">
                  Generated certificates remain DOCX files, preserving the uploaded template layout without requiring LibreOffice.
                </p>
                <p className="mb-3 text-xs text-gray-500">
                  Download a sample to check the active template with sample details.
                </p>
                <a
                  href="/admin/clearance-template/sample"
                  target="_blank"
                  rel="noopener noreferrer"
                  className="mb-4 inline-flex items-center gap-2 rounded-lg border border-indigo-200 px-3 py-2 text-sm font-medium text-indigo-700 hover:bg-indigo-50"
                >
                  <DocumentArrowDownIcon className="h-4 w-4" />
                  Download sample DOCX
                </a>
                <div className="mb-4 rounded-lg bg-gray-50 p-3 font-mono text-xs leading-6 text-gray-700">
                  {[
                    'clearance_number',
                    'establishment_name',
                    'business_type_name',
                    'proponent',
                    'address',
                    'expires_at',
                    'issue_day',
                    'issue_month',
                    'issue_year',
                    'issued_at'
                  ].map((variable) => (
                    <span key={variable} className="mr-3 inline-block">{`\${${variable}}`}</span>
                  ))}
                </div>

                <form onSubmit={handleTemplateUpload}>
                  <input
                    type="file"
                    accept=".docx"
                    onChange={(event) => setTemplateFile(event.target.files?.[0] || null)}
                    className="block w-full text-sm text-gray-700 file:mr-3 file:rounded-md file:border-0 file:bg-indigo-50 file:px-3 file:py-2 file:text-sm file:font-medium file:text-indigo-700"
                  />
                  <p className="mt-1 text-xs text-gray-500">DOCX only, maximum 10 MB.</p>
                  <div className="mt-6 flex flex-wrap justify-end gap-2">
                    {hasCustomTemplate && (
                      <button
                        type="button"
                        onClick={handleResetTemplate}
                        disabled={isSavingTemplate}
                        className="mr-auto rounded-lg border border-gray-300 px-3 py-2 text-sm text-gray-700 hover:bg-gray-50 disabled:opacity-50"
                      >
                        Restore default
                      </button>
                    )}
                    <button
                      type="button"
                      onClick={() => setTemplateModalOpen(false)}
                      className="rounded-lg border border-gray-300 px-3 py-2 text-sm text-gray-700 hover:bg-gray-50"
                    >
                      Cancel
                    </button>
                    <button
                      type="submit"
                      disabled={!templateFile || isSavingTemplate}
                      className="rounded-lg bg-indigo-600 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-700 disabled:opacity-50"
                    >
                      {isSavingTemplate ? 'Saving...' : 'Upload template'}
                    </button>
                  </div>
                </form>
              </div>
            </div>
          </div>
        )}

        {/* Modal */}
        <EstablishmentModal 
          isOpen={modalOpen} 
          onClose={() => {
            setModalOpen(false);
            setEditingEstablishment(null);
          }} 
          businessTypes={businessTypes} 
          editingEstablishment={editingEstablishment}
        />

        {/* Inspection History Modal */}
        {inspectionHistoryModal && selectedEstablishment && (
          <div className="fixed inset-0 z-50 overflow-y-auto">
            <div className="flex items-center justify-center min-h-screen px-4 pt-4 pb-20 text-center sm:block sm:p-0">
              {/* Background overlay */}
              <div 
                className="fixed inset-0 transition-opacity bg-gray-500 bg-opacity-75" 
                onClick={() => setInspectionHistoryModal(false)}
              ></div>

              {/* Modal panel */}
              <div className="inline-block w-full max-w-4xl my-8 overflow-hidden text-left align-middle transition-all transform bg-white shadow-xl rounded-lg">
                {/* Header */}
                <div className="px-6 py-4 bg-gradient-to-r from-blue-600 to-blue-700 border-b border-blue-100">
                  <div className="flex items-center justify-between">
                    <div className="flex items-center space-x-3">
                      <div className="p-2 bg-white/20 rounded-lg">
                        <BuildingOfficeIcon className="w-5 h-5 text-white" />
                      </div>
                      <div>
                        <h3 className="text-lg font-semibold text-white">Inspection History</h3>
                        <p className="text-sm text-blue-100">{selectedEstablishment.name}</p>
                      </div>
                    </div>
                    <button
                      onClick={() => setInspectionHistoryModal(false)}
                      className="p-2 text-white hover:text-white/80 hover:bg-white/10 rounded-lg transition-colors"
                    >
                      <XMarkIcon className="w-5 h-5" />
                    </button>
                  </div>
                </div>

                {/* Establishment Details */}
                <div className="px-6 py-4 bg-gray-50 border-b border-gray-200">
                  <div className="grid grid-cols-2 md:grid-cols-4 gap-4 text-sm">
                    <div>
                      <span className="font-medium text-gray-700">Proponent:</span>
                      <p className="text-gray-600">{selectedEstablishment.proponent || 'N/A'}</p>
                    </div>
                    <div>
                      <span className="font-medium text-gray-700">Email:</span>
                      <p className="text-gray-600 truncate">{selectedEstablishment.email || 'N/A'}</p>
                    </div>
                    <div>
                      <span className="font-medium text-gray-700">Capacity:</span>
                      <p className="text-gray-600">{selectedEstablishment.total_capacity || 'N/A'}</p>
                    </div>
                    <div>
                      <span className="font-medium text-gray-700">Rooms:</span>
                      <p className="text-gray-600">{selectedEstablishment.number_of_rooms || 'N/A'}</p>
                    </div>
                    <div>
                      <span className="font-medium text-gray-700">Employees:</span>
                      <p className="text-gray-600">{selectedEstablishment.number_of_employees || 'N/A'}</p>
                    </div>
                    <div>
                      <span className="font-medium text-gray-700">Barangay:</span>
                      <p className="text-gray-600">{selectedEstablishment.Barangay || 'N/A'}</p>
                    </div>
                    <div>
                      <span className="font-medium text-gray-700">Type:</span>
                      <p className="text-gray-600">{selectedEstablishment.business_type?.name || 'N/A'}</p>
                    </div>
                    <div>
                      <span className="font-medium text-gray-700">Status:</span>
                      <div className="mt-1">
                        {getStatusBadge(selectedEstablishment.status)}
                      </div>
                    </div>
                  </div>

                  {/* Conditional Field Responses */}
                  {inspectionHistory.length > 0 && inspectionHistory[0].conditional_field_responses && Object.keys(inspectionHistory[0].conditional_field_responses).length > 0 && (
                    <div className="mt-4 pt-4 border-t border-gray-200">
                      <h5 className="text-sm font-medium text-gray-700 mb-3">Updated Conditional Question Responses:</h5>
                      <div className="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-3">
                        {Object.entries(inspectionHistory[0].conditional_field_responses).map(([questionId, questionData]) => (
                          <div 
                            key={questionId} 
                            className={`rounded-lg p-3 border ${
                              questionData.is_expired 
                                ? 'bg-red-50 border-red-200' 
                                : 'bg-blue-50 border-blue-200'
                            }`}
                          >
                            <div className={`text-xs font-medium mb-2 ${
                              questionData.is_expired ? 'text-red-800' : 'text-blue-800'
                            }`}>
                              {questionData.question_text}
                            </div>
                            
                            {/* Display Question Name if available */}
                            {questionData.question_name && (
                              <div className={`text-xs font-medium mb-2 ${
                                questionData.is_expired ? 'text-red-700' : 'text-blue-700'
                              }`}>
                                {questionData.question_name}
                              </div>
                            )}
                            
                            {/* Display Response Value */}
                            {questionData.response && (
                              <div className={`text-xs font-medium mb-2 ${
                                questionData.is_expired ? 'text-red-700' : 'text-gray-700'
                              }`}>
                                Response: <span className={
                                  questionData.is_expired ? 'text-red-900' : 'text-gray-900'
                                }>{
                                  questionData.response === 'N/A' || questionData.response === 'not applicable' || questionData.response === 'Not Applicable' 
                                    ? 'N/A' 
                                    : questionData.response
                                }</span>
                              </div>
                            )}
                            
                            {questionData.is_expired && questionData.expired_notes && (
                              <div className="text-xs font-medium text-red-600 mb-2">
                                ⚠️ {questionData.expired_notes}
                              </div>
                            )}
                            <div className="space-y-1">
                              {Object.entries(questionData.fields).map(([fieldName, fieldValue]) => (
                                <div key={fieldName} className="text-xs">
                                  <span className={`font-medium capitalize ${
                                    questionData.is_expired ? 'text-red-700' : 'text-gray-700'
                                  }`}>
                                    {fieldName.replace(/_/g, ' ')}:
                                  </span>
                                  <span className={`ml-1 ${
                                    questionData.is_expired ? 'text-red-900' : 'text-gray-900'
                                  }`}>
                                    {fieldValue || 'N/A'}
                                  </span>
                                </div>
                              ))}
                            </div>
                          </div>
                        ))}
                      </div>
                    </div>
                  )}
                </div>

                {/* Content */}
                <div className="px-6 py-4">
                  {loadingHistory ? (
                    <div className="flex items-center justify-center py-12">
                      <div className="animate-spin rounded-full h-8 w-8 border-b-2 border-blue-600"></div>
                      <span className="ml-3 text-gray-600">Loading inspection history...</span>
                    </div>
                  ) : inspectionHistory.length === 0 ? (
                    <div className="text-center py-12">
                      <div className="p-3 bg-gray-100 rounded-full inline-flex mb-4">
                        <EyeIcon className="w-6 h-6 text-gray-400" />
                      </div>
                      <h4 className="text-lg font-medium text-gray-900 mb-2">No Inspection History</h4>
                      <p className="text-gray-500">This establishment hasn't been inspected yet.</p>
                    </div>
                  ) : (
                    <div className="space-y-4">
                      {inspectionHistory.map((inspection) => (
                        <div key={inspection.id} className="border border-gray-200 rounded-lg p-4 hover:shadow-md transition-shadow">
                          <div className="flex items-start justify-between mb-3">
                            <div className="flex-1">
                              <div className="flex items-center space-x-3 mb-2">
                                <h4 className="font-semibold text-gray-900">{inspection.inspection.title}</h4>
                                {getComplianceBadge(inspection.compliance_status)}
                              </div>
                              <div className="flex items-center space-x-4 text-sm text-gray-600">
                                <div className="flex items-center">
                                  <CalendarIcon className="w-4 h-4 mr-1" />
                                  {formatDate(inspection.created_at)}
                                </div>
                                {inspection.staff && (
                                  <div className="flex items-center">
                                    <UserIcon className="w-4 h-4 mr-1" />
                                    {inspection.staff.name}
                                  </div>
                                )}
                                <div className="flex items-center">
                                  <span className="text-xs px-2 py-1 bg-gray-100 rounded-full">
                                    {inspection.inspection.quarter}
                                  </span>
                                </div>
                              </div>
                            </div>
                          </div>

                          {/* Response Summary */}
                          {inspection.responses_summary && (
                            <div className="mt-3 pt-3 border-t border-gray-100">
                              <div className="flex items-center justify-between text-sm">
                                <div className="flex items-center space-x-4">
                                  <span className="text-gray-600">Responses:</span>
                                  <div className="flex items-center space-x-2">
                                    <span className="flex items-center text-green-600">
                                      <CheckCircleIcon className="w-4 h-4 mr-1" />
                                      {inspection.responses_summary.compliant}
                                    </span>
                                    <span className="flex items-center text-red-600">
                                      <XCircleIcon className="w-4 h-4 mr-1" />
                                      {inspection.responses_summary.non_compliant}
                                    </span>
                                    <span className="flex items-center text-gray-500">
                                      <QuestionMarkCircleIcon className="w-4 h-4 mr-1" />
                                      {inspection.responses_summary.na}
                                    </span>
                                  </div>
                                </div>
                                <span className="text-gray-500">
                                  {inspection.responses_summary.total} questions
                                </span>
                              </div>
                            </div>
                          )}
                        </div>
                      ))}
                    </div>
                  )}
                </div>

                {/* Footer */}
                <div className="px-6 py-3 bg-gray-50 border-t border-gray-200 rounded-b-lg">
                  <div className="flex justify-end">
                    <button
                      onClick={() => setInspectionHistoryModal(false)}
                      className="px-4 py-2 text-sm font-medium text-gray-700 bg-white border border-gray-300 rounded-lg hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-blue-500"
                    >
                      Close
                    </button>
                  </div>
                </div>
              </div>
            </div>
          </div>
        )}

        {/* Penalties Modal */}
        {penaltiesModal && selectedEstablishment && (
          <div className="fixed inset-0 z-50 overflow-y-auto">
            <div className="flex items-center justify-center min-h-screen px-4 pt-4 pb-20 text-center sm:block sm:p-0">
              {/* Background overlay */}
              <div 
                className="fixed inset-0 transition-opacity bg-gray-500 bg-opacity-75" 
                onClick={() => setPenaltiesModal(false)}
              ></div>

              {/* Modal panel */}
              <div className="inline-block w-full max-w-5xl my-8 overflow-hidden text-left align-middle transition-all transform bg-white shadow-2xl rounded-2xl">
                {/* Header */}
                <div className="px-6 py-6 bg-gradient-to-r from-orange-600 via-orange-600 to-red-600 border-b border-orange-100">
                  <div className="flex items-center justify-between">
                    <div className="flex items-center space-x-4">
                      <div className="p-3 bg-white/20 backdrop-blur-sm rounded-xl shadow-lg">
                        <ExclamationTriangleIcon className="w-6 h-6 text-white" />
                      </div>
                      <div>
                        <h3 className="text-xl font-bold text-white">Penalties & Violations</h3>
                        <p className="text-sm text-orange-100 font-medium">{selectedEstablishment.name}</p>
                      </div>
                    </div>
                    <button
                      onClick={() => setPenaltiesModal(false)}
                      className="p-2 text-white hover:text-white/80 hover:bg-white/10 rounded-lg transition-all duration-200"
                    >
                      <XMarkIcon className="w-6 h-6" />
                    </button>
                  </div>
                </div>

                {/* Statistics Cards */}
                {!loadingPenalties && penalties.length > 0 && (
                  <div className="px-6 py-4 bg-gradient-to-br from-gray-50 to-gray-100 border-b border-gray-200">
                    <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-4">
                      <div className="bg-white rounded-xl shadow-sm border border-gray-200 p-4 hover:shadow-md transition-shadow">
                        <div className="flex items-center">
                          <div className="p-2 bg-orange-100 rounded-lg">
                            <ExclamationTriangleIcon className="w-5 h-5 text-orange-600" />
                          </div>
                          <div className="ml-3">
                            <p className="text-xs font-medium text-gray-600 uppercase tracking-wide">Total Penalties</p>
                            <p className="text-xl font-bold text-gray-900">{penalties.length}</p>
                          </div>
                        </div>
                      </div>
                      
                      <div className="bg-white rounded-xl shadow-sm border border-gray-200 p-4 hover:shadow-md transition-shadow">
                        <div className="flex items-center">
                          <div className="p-2 bg-red-100 rounded-lg">
                            <span className="text-red-600 font-bold text-sm">₱</span>
                          </div>
                          <div className="ml-3">
                            <p className="text-xs font-medium text-gray-600 uppercase tracking-wide">Total Amount</p>
                            <p className="text-xl font-bold text-gray-900">
                              ₱{penalties.reduce((sum, p) => sum + (parseFloat(p.amount) || 0), 0).toLocaleString()}
                            </p>
                          </div>
                        </div>
                      </div>

                      <div className="bg-white rounded-xl shadow-sm border border-gray-200 p-4 hover:shadow-md transition-shadow">
                        <div className="flex items-center">
                          <div className="p-2 bg-yellow-100 rounded-lg">
                            <span className="text-yellow-600 font-bold text-sm">⏱</span>
                          </div>
                          <div className="ml-3">
                            <p className="text-xs font-medium text-gray-600 uppercase tracking-wide">Unpaid</p>
                            <p className="text-xl font-bold text-gray-900">
                              {penalties.filter(p => (p.status || 'pending') === 'pending' || (p.status || 'pending') === 'unpaid').length}
                            </p>
                          </div>
                        </div>
                      </div>

                      <div className="bg-white rounded-xl shadow-sm border border-gray-200 p-4 hover:shadow-md transition-shadow">
                        <div className="flex items-center">
                          <div className="p-2 bg-green-100 rounded-lg">
                            <span className="text-green-600 font-bold text-sm">✓</span>
                          </div>
                          <div className="ml-3">
                            <p className="text-xs font-medium text-gray-600 uppercase tracking-wide">Paid</p>
                            <p className="text-xl font-bold text-gray-900">
                              {penalties.filter(p => p.status === 'paid').length}
                            </p>
                          </div>
                        </div>
                      </div>

                      <div className="bg-white rounded-xl shadow-sm border border-gray-200 p-4 hover:shadow-md transition-shadow">
                        <div className="flex items-center">
                          <div className="p-2 bg-blue-100 rounded-lg">
                            <span className="text-blue-600 font-bold text-sm">1st</span>
                          </div>
                          <div className="ml-3">
                            <p className="text-xs font-medium text-gray-600 uppercase tracking-wide">1st Offense</p>
                            <p className="text-xl font-bold text-gray-900">
                              {penalties.filter(p => p.offenseNumber === 1).length}
                            </p>
                          </div>
                        </div>
                      </div>
                    </div>
                  </div>
                )}

                {/* Establishment Details */}
                <div className="px-6 py-4 bg-white border-b border-gray-200">
                  <h4 className="text-sm font-semibold text-gray-900 mb-3 flex items-center">
                    <BuildingOfficeIcon className="w-4 h-4 mr-2 text-gray-600" />
                    Establishment Information
                  </h4>
                  <div className="grid grid-cols-2 md:grid-cols-4 gap-4 text-sm">
                    <div className="bg-gray-50 rounded-lg p-3">
                      <span className="font-medium text-gray-700 text-xs uppercase tracking-wide block mb-1">Proponent</span>
                      <p className="text-gray-900 font-medium">{selectedEstablishment.proponent || 'N/A'}</p>
                    </div>
                    <div className="bg-gray-50 rounded-lg p-3">
                      <span className="font-medium text-gray-700 text-xs uppercase tracking-wide block mb-1">Email</span>
                      <p className="text-gray-900 font-medium truncate">{selectedEstablishment.email || 'N/A'}</p>
                    </div>
                    <div className="bg-gray-50 rounded-lg p-3">
                      <span className="font-medium text-gray-700 text-xs uppercase tracking-wide block mb-1">Barangay</span>
                      <p className="text-gray-900 font-medium">{selectedEstablishment.Barangay || 'N/A'}</p>
                    </div>
                    <div className="bg-gray-50 rounded-lg p-3">
                      <span className="font-medium text-gray-700 text-xs uppercase tracking-wide block mb-1">Business Type</span>
                      <p className="text-gray-900 font-medium">{selectedEstablishment.business_type?.name || 'N/A'}</p>
                    </div>
                  </div>
                </div>

                {/* Content */}
                <div className="px-6 py-4 max-h-96 overflow-y-auto">
                  {loadingPenalties ? (
                    <div className="flex flex-col items-center justify-center py-16">
                      <div className="animate-spin rounded-full h-12 w-12 border-b-2 border-orange-600 mb-4"></div>
                      <span className="text-gray-600 font-medium">Loading penalties...</span>
                    </div>
                  ) : penalties.length === 0 ? (
                    <div className="text-center py-16">
                      <div className="p-4 bg-gradient-to-br from-green-50 to-green-100 rounded-full inline-flex mb-4">
                        <ExclamationTriangleIcon className="w-8 h-8 text-green-500" />
                      </div>
                      <h4 className="text-xl font-semibold text-gray-900 mb-2">No Penalties Found</h4>
                      <p className="text-gray-600 max-w-md mx-auto">This establishment has a clean record with no penalties or violations recorded.</p>
                      <div className="mt-4 inline-flex items-center px-3 py-1 bg-green-100 text-green-800 rounded-full text-sm font-medium">
                        <span className="w-2 h-2 bg-green-500 rounded-full mr-2"></span>
                        Compliant Status
                      </div>
                    </div>
                  ) : (
                    <div className="space-y-4">
                      {penalties.map((penalty, index) => {
                        // Ensure severity has default values
                        const severity = penalty.severity || { color: 'gray', label: 'Unknown', level: 'Unknown' };
                        const offenseNumber = penalty.offenseNumber || (index + 1);
                        const offenseLevel = penalty.offenseLevel || `${index + 1}${index === 0 ? 'st' : index === 1 ? 'nd' : index === 2 ? 'rd' : 'th'}`;
                        const currentStatus = penalty.status || 'unpaid'; // Default to unpaid
                        
                        return (
                        <div key={penalty.id} className="bg-white border border-gray-200 rounded-xl p-5 hover:shadow-lg transition-all duration-300 hover:border-orange-200">
                          <div className="flex items-start justify-between mb-4">
                            <div className="flex-1">
                              <div className="flex items-center space-x-3 mb-3">
                                <div className="flex items-center space-x-2">
                                  <span className={`flex items-center justify-center w-10 h-10 rounded-lg font-bold text-sm text-white ${
                                    offenseNumber === 1 ? 'bg-yellow-500' :
                                    offenseNumber === 2 ? 'bg-orange-500' :
                                    'bg-red-500'
                                  }`}>
                                    {offenseLevel}
                                  </span>
                                  <div>
                                    <h4 className="font-bold text-gray-900 text-lg">{penalty.type || 'Violation'}</h4>
                                    <div className="flex items-center space-x-2 mt-1">
                                      <span className={`inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium ${
                                        severity.color === 'yellow' ? 'bg-yellow-100 text-yellow-800' :
                                        severity.color === 'orange' ? 'bg-orange-100 text-orange-800' :
                                        severity.color === 'red' ? 'bg-red-100 text-red-800' :
                                        severity.color === 'purple' ? 'bg-purple-100 text-purple-800' :
                                        'bg-gray-100 text-gray-800'
                                      }`}>
                                        {severity.label} - {severity.level} Severity
                                      </span>
                                      <span className={`inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium ${
                                        severity.color === 'yellow' ? 'bg-yellow-100 text-yellow-800' :
                                        severity.color === 'orange' ? 'bg-orange-100 text-orange-800' :
                                        severity.color === 'red' ? 'bg-red-100 text-red-800' :
                                        severity.color === 'purple' ? 'bg-purple-100 text-purple-800' :
                                        'bg-gray-100 text-gray-800'
                                      }`}>
                                        {offenseLevel} Offense
                                      </span>
                                    </div>
                                  </div>
                                </div>
                                <div className="flex items-center space-x-2">
                                  <span className={`inline-flex items-center px-3 py-1 rounded-full text-xs font-bold uppercase tracking-wide shadow-sm ${
                                    currentStatus === 'paid' 
                                      ? 'bg-gradient-to-r from-green-100 to-green-200 text-green-800 border border-green-300' 
                                      : currentStatus === 'pending' || currentStatus === 'unpaid'
                                      ? 'bg-gradient-to-r from-yellow-100 to-yellow-200 text-yellow-800 border border-yellow-300'
                                      : 'bg-gradient-to-r from-red-100 to-red-200 text-red-800 border border-red-300'
                                  }`}>
                                    <span className={`w-2 h-2 rounded-full mr-2 ${
                                      currentStatus === 'paid' ? 'bg-green-500' : currentStatus === 'pending' || currentStatus === 'unpaid' ? 'bg-yellow-500' : 'bg-red-500'
                                    }`}></span>
                                    {currentStatus === 'paid' ? 'Paid' : currentStatus === 'pending' || currentStatus === 'unpaid' ? 'Unpaid' : 'Unknown'}
                                  </span>
                                  
                                  {/* Action Button */}
                                  {currentStatus !== 'paid' && (
                                    <button
                                      onClick={() => handleUpdatePenaltyStatus(penalty.id, 'paid')}
                                      className="inline-flex items-center px-3 py-1 text-xs font-medium text-white bg-green-600 hover:bg-green-700 rounded-lg transition-colors duration-200 shadow-sm hover:shadow-md"
                                      title="Mark as Paid"
                                    >
                                      <CheckCircleIcon className="w-3 h-3 mr-1" />
                                      Mark Paid
                                    </button>
                                  )}
                                </div>
                              </div>
                              
                              <div className="grid grid-cols-1 md:grid-cols-4 gap-4 mb-3">
                                <div className="flex items-center space-x-2">
                                  <div className="p-2 bg-gray-100 rounded-lg">
                                    <CalendarIcon className="w-4 h-4 text-gray-600" />
                                  </div>
                                  <div>
                                    <p className="text-xs text-gray-500 uppercase tracking-wide">Date Issued</p>
                                    <p className="text-sm font-semibold text-gray-900">{formatDate(penalty.created_at)}</p>
                                  </div>
                                </div>
                                
                                <div className="flex items-center space-x-2">
                                  <div className="p-2 bg-red-100 rounded-lg">
                                    <span className="text-red-600 font-bold">₱</span>
                                  </div>
                                  <div>
                                    <p className="text-xs text-gray-500 uppercase tracking-wide">Amount</p>
                                    <p className="text-sm font-bold text-gray-900">₱{parseFloat(penalty.amount || 0).toLocaleString()}</p>
                                  </div>
                                </div>

                                {penalty.due_date && (
                                  <div className="flex items-center space-x-2">
                                    <div className="p-2 bg-orange-100 rounded-lg">
                                      <span className="text-orange-600 font-bold text-sm">⏰</span>
                                    </div>
                                    <div>
                                      <p className="text-xs text-gray-500 uppercase tracking-wide">Due Date</p>
                                      <p className="text-sm font-semibold text-gray-900">{formatDate(penalty.due_date)}</p>
                                    </div>
                                  </div>
                                )}

                                <div className="flex items-center space-x-2">
                                  <div className={`p-2 rounded-lg ${
                                    currentStatus === 'paid' ? 'bg-green-100' : 'bg-yellow-100'
                                  }`}>
                                    {currentStatus === 'paid' ? (
                                      <CheckCircleIcon className="w-4 h-4 text-green-600" />
                                    ) : (
                                      <XCircleIcon className="w-4 h-4 text-yellow-600" />
                                    )}
                                  </div>
                                  <div>
                                    <p className="text-xs text-gray-500 uppercase tracking-wide">Status</p>
                                    <p className={`text-sm font-semibold ${
                                      currentStatus === 'paid' ? 'text-green-700' : 'text-yellow-700'
                                    }`}>
                                      {currentStatus === 'paid' ? 'Paid' : 'Unpaid'}
                                    </p>
                                  </div>
                                </div>
                              </div>

                              {/* Severity Progress Bar */}
                              <div className="mb-3">
                                <div className="flex items-center justify-between mb-1">
                                  <span className="text-xs font-medium text-gray-700">Severity Level</span>
                                  <span className="text-xs font-medium text-gray-900">{severity.level}</span>
                                </div>
                                <div className="w-full bg-gray-200 rounded-full h-2">
                                  <div 
                                    className={`h-2 rounded-full ${
                                      severity.color === 'yellow' ? 'bg-yellow-500' :
                                      severity.color === 'orange' ? 'bg-orange-500' :
                                      severity.color === 'red' ? 'bg-red-500' :
                                      severity.color === 'purple' ? 'bg-purple-500' :
                                      'bg-gray-500'
                                    }`}
                                    style={{
                                      width: severity.level === 'Low' ? '25%' :
                                             severity.level === 'Medium' ? '50%' :
                                             severity.level === 'High' ? '75%' : 
                                             severity.level === 'Very High' ? '100%' : '10%'
                                    }}
                                  ></div>
                                </div>
                              </div>
                            </div>
                          </div>
                          
                          {penalty.description && (
                            <div className="mt-4 pt-4 border-t border-gray-100">
                              <h5 className="text-xs font-semibold text-gray-700 uppercase tracking-wide mb-2">Violation Details</h5>
                              <p className="text-sm text-gray-700 leading-relaxed bg-gray-50 rounded-lg p-3">{penalty.description}</p>
                            </div>
                          )}

                          {penalty.violation_type && (
                            <div className="mt-3 flex items-center space-x-2">
                              <span className="text-xs font-medium text-gray-500">Category:</span>
                              <span className="inline-flex items-center px-2 py-1 bg-blue-100 text-blue-800 rounded-md text-xs font-medium">
                                {penalty.violation_type}
                              </span>
                            </div>
                          )}

                          {/* Offense Level Indicator */}
                          <div className="mt-4 flex items-center justify-between p-3 bg-gray-50 rounded-lg">
                            <div className="flex items-center space-x-3">
                              <span className="text-xs font-medium text-gray-600">Offense Progress:</span>
                              <div className="flex space-x-1">
                                {[1, 2, 3].map((level) => (
                                  <div
                                    key={level}
                                    className={`w-8 h-2 rounded-full ${
                                      level <= offenseNumber
                                        ? level === 1 ? 'bg-yellow-500' :
                                          level === 2 ? 'bg-orange-500' : 'bg-red-500'
                                        : 'bg-gray-300'
                                    }`}
                                  ></div>
                                ))}
                              </div>
                            </div>
                            <span className={`text-xs font-medium ${
                              offenseNumber === 1 ? 'text-yellow-700' :
                              offenseNumber === 2 ? 'text-orange-700' :
                              'text-red-700'
                            }`}>
                              {offenseLevel} Offense
                            </span>
                          </div>
                        </div>
                        );
                      })}
                    </div>
                  )}
                </div>

                {/* Footer */}
                <div className="px-6 py-4 bg-gradient-to-r from-gray-50 to-gray-100 border-t border-gray-200 rounded-b-2xl">
                  <div className="flex items-center justify-between">
                    <div className="text-sm text-gray-600">
                      {penalties.length > 0 && (
                        <span className="font-medium">Last updated: {formatDate(penalties[0].updated_at || penalties[0].created_at)}</span>
                      )}
                    </div>
                    <div className="flex space-x-3">
                      <button
                        onClick={() => setPenaltiesModal(false)}
                        className="px-6 py-2 text-sm font-medium text-gray-700 bg-white border border-gray-300 rounded-lg hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-orange-500 focus:border-orange-500 transition-all duration-200"
                      >
                        Close
                      </button>
                    </div>
                  </div>
                </div>
              </div>
            </div>
          </div>
        )}

        {/* Table Card */}
        <div className="bg-white rounded-lg shadow-sm border border-gray-100 overflow-hidden">
          <div className="px-4 py-3 bg-gradient-to-r from-gray-50 to-gray-100 border-b border-gray-200">
            <div className="flex items-center justify-between">
              <h3 className="text-base font-bold text-gray-900">Establishment List</h3>
              <div className="text-xs text-gray-600">
                {paginatedEstablishments.length} of {totalItems} establishments
              </div>
            </div>
          </div>
          <div className="overflow-x-auto">
            <table className="min-w-full divide-y divide-gray-200">
              <thead className="bg-gray-50">
                <tr>
                  {['Name', 'Proponent', 'Type', 'Barangay', 'Email', 'Status', 'Actions'].map((col) => (
                    <th
                      key={col}
                      className="px-2 py-2 text-left text-xs font-semibold text-gray-700 uppercase tracking-wider"
                    >
                      {col}
                    </th>
                  ))}
                </tr>
              </thead>
              <tbody className="bg-white divide-y divide-gray-100">
                {paginatedEstablishments.length > 0 ? (
                  paginatedEstablishments.map((est) => (
                    <tr
                      key={est.id}
                      className="hover:bg-gray-50 transition-colors duration-200"
                    >
                      <td className="px-2 py-2 whitespace-nowrap">
                        <div className="flex items-center">
                          <div className="flex-shrink-0 h-5 w-5 bg-gradient-to-br from-blue-500 to-blue-600 rounded flex items-center justify-center">
                            <BuildingOfficeIcon className="h-2.5 w-2.5 text-white" />
                          </div>
                          <div className="ml-1.5">
                            <div className="text-xs font-medium text-gray-900 truncate max-w-[120px]">{est.name}</div>
                          </div>
                        </div>
                      </td>
                      <td className="px-2 py-2 whitespace-nowrap text-xs text-gray-600 truncate max-w-[100px]">{est.proponent || 'N/A'}</td>
                      <td className="px-2 py-2 whitespace-nowrap">
                        <span className="inline-flex items-center px-1.5 py-0.5 rounded-full text-xs font-medium bg-blue-50 text-blue-700 border border-blue-200">
                          <div className="max-w-xs overflow-hidden text-ellipsis whitespace-nowrap" title={est.business_type?.name || 'N/A'}>
                            {est.business_type?.name || 'N/A'}
                          </div>
                        </span>
                      </td>
                      <td className="px-2 py-2 whitespace-nowrap text-xs text-gray-600 truncate max-w-[80px]">{est.Barangay || 'N/A'}</td>
                      <td className="px-2 py-2 whitespace-nowrap">
                        <div className="flex items-center">
                          <div className="flex-shrink-0">
                            <EnvelopeIcon className="h-3 w-3 text-gray-400" />
                          </div>
                          <div className="ml-1">
                            <div className="text-xs text-gray-900 truncate max-w-[100px]">{est.email || 'N/A'}</div>
                          </div>
                        </div>
                      </td>
                      <td className="px-2 py-2 whitespace-nowrap">
                        {getStatusBadge(est.status)}
                      </td>
                      <td className="px-2 py-2 whitespace-nowrap">
                        <div className="flex items-center space-x-1">
                          <button
                            onClick={() => handleIssueCertificate(est)}
                            disabled={issuingCertificateId === est.id || checkingCertificateId === est.id}
                            className="inline-flex items-center gap-1 px-2 py-1 text-xs font-medium text-indigo-700 rounded hover:bg-indigo-50 disabled:opacity-50"
                            title="Generate and download a renewed environmental clearance"
                          >
                            <DocumentArrowDownIcon className="h-3.5 w-3.5" />
                            {checkingCertificateId === est.id ? 'Checking...' : issuingCertificateId === est.id ? 'Issuing...' : 'Generate'}
                          </button>

                          <Link
                            href={`/admin/establishments/${est.id}/certificates`}
                            className="inline-flex items-center gap-1 px-1.5 py-1 text-xs font-medium text-indigo-600 rounded hover:bg-indigo-50"
                            title="View generated certificates"
                            aria-label={`View generated certificates for ${est.name}`}
                          >
                            <DocumentTextIcon className="h-3.5 w-3.5" />
                            Certificates
                          </Link>

                          {/* View */}
                          <button
                            onClick={() => handleViewInspectionHistory(est)}
                            className="inline-flex items-center px-1.5 py-1 text-xs font-medium text-blue-600 hover:text-blue-800 hover:bg-blue-50 rounded transition-all duration-200 border border-transparent hover:border-blue-200"
                            title="View Inspection History"
                          >
                            <EyeIcon className="h-3 w-3" />
                          </button>

                          {/* Penalties */}
                          <button
                            onClick={() => handleViewPenalties(est)}
                            className="inline-flex items-center px-1.5 py-1 text-xs font-medium text-orange-600 hover:text-orange-800 hover:bg-orange-50 rounded transition-all duration-200 border border-transparent hover:border-orange-200"
                            title="View Penalties"
                          >
                            <ExclamationTriangleIcon className="h-3 w-3" />
                          </button>

                          {/* Edit */}
                          <button
                            onClick={() => handleEdit(est)}
                            className="inline-flex items-center px-1.5 py-1 text-xs font-medium text-green-600 hover:text-green-800 hover:bg-green-50 rounded transition-all duration-200 border border-transparent hover:border-green-200"
                            title="Edit"
                          >
                            <PencilSquareIcon className="h-3 w-3" />
                          </button>

                          {/* Deactivate/Delete */}
                          {est.status === 'inactive' ? (
                            <button
                              onClick={() => handleDelete(est.id)}
                              className="inline-flex items-center px-1.5 py-1 text-xs font-medium text-red-600 hover:text-red-800 hover:bg-red-50 rounded transition-all duration-200 border border-transparent hover:border-red-200"
                              title="Permanently delete"
                            >
                              <TrashIcon className="h-3 w-3" />
                            </button>
                          ) : (
                            <button
                              onClick={() => handleDeactivate(est.id)}
                              className="inline-flex items-center px-1.5 py-1 text-xs font-medium text-orange-600 hover:text-orange-800 hover:bg-orange-50 rounded transition-all duration-200 border border-transparent hover:border-orange-200"
                              title="Deactivate"
                            >
                              <TrashIcon className="h-3 w-3" />
                            </button>
                          )}
                        </div>
                      </td>
                    </tr>
                  ))
                ) : (
                  <tr>
                    <td colSpan="7" className="px-4 py-8 text-center">
                      <div className="flex flex-col items-center">
                        <div className="p-2 bg-gray-100 rounded-full mb-2">
                          <BuildingOfficeIcon className="h-5 w-5 text-gray-400" />
                        </div>
                        <p className="text-sm font-medium text-gray-900 mb-1">
                          {searchTerm ? 'No establishments found' : 'No establishments available'}
                        </p>
                        <p className="text-xs text-gray-500">
                          {searchTerm ? 'Try adjusting your search terms' : 'Add your first establishment to get started'}
                        </p>
                      </div>
                    </td>
                  </tr>
                )}
              </tbody>
            </table>
          </div>
          
          {/* Pagination */}
          <Pagination 
            currentPage={currentPage}
            totalPages={totalPages}
            onPageChange={setCurrentPage}
            itemsPerPage={itemsPerPage}
            totalItems={totalItems}
          />
        </div>
      </div>
    </AuthenticatedLayout>
  );
}
