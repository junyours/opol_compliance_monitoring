import { useState } from 'react';
import Dropdown from '@/Components/Dropdown';
import NavLink from '@/Components/NavLink';
import EmailVerificationSuccessModal from '@/Components/EmailVerificationSuccessModal';

import {
    HomeIcon,
    BuildingOffice2Icon,
    Squares2X2Icon,
    ClipboardDocumentListIcon,
    WrenchScrewdriverIcon,
    UserCircleIcon,
    ClipboardDocumentCheckIcon,
    ChartBarIcon,
    Bars3Icon,
    BellIcon,
    Cog6ToothIcon,
    ArrowRightOnRectangleIcon,
    UserIcon,
    DocumentTextIcon,
    RectangleStackIcon,
    BuildingOfficeIcon,
    ArchiveBoxIcon,
    ArrowPathRoundedSquareIcon,
    ClipboardIcon,
    DocumentChartBarIcon
} from '@heroicons/react/24/outline';
import Inspection from '@/Pages/Admin/Inspection';

export default function Authenticated({ user, header, children }) {
    const [sidebarOpen, setSidebarOpen] = useState(false);

    return (
        <div className="min-h-screen bg-[#f4f7fb] flex">

            {/* SIDEBAR */}
            <aside
                id="admin-sidebar"
                className={`
                    fixed inset-y-0 left-0 z-40 w-64 will-change-transform
                    bg-white border-r border-gray-200
                    transform transition-transform duration-300 ease-in-out motion-reduce:transition-none
                    overflow-y-auto
                    ${sidebarOpen ? 'translate-x-0' : '-translate-x-full'}
                `}
            >
                {/* LOGO */}
                <div className="h-16 flex items-center px-4 border-b border-gray-200 bg-gradient-to-r from-blue-50 to-indigo-50">
                    <div className="flex items-center space-x-2">
                        <img src="/images/logo.png" alt="Logo" className="h-7 w-auto" />
                        <div className="flex flex-col leading-tight">
                            <span className="text-xs font-semibold text-gray-800">Compliance Monitoring</span>
                            <span className="text-xs text-gray-600">System</span>
                        </div>
                    </div>
                </div>

                <nav className="mt-6 px-3">
                    <ul className="space-y-1">

                         {/* SECTION LABEL */}
                        <li className="mt-6 px-4 text-xs font-semibold text-gray-400 uppercase tracking-wider">
                            Inspection Management
                        </li>

                        
                       

                         {/* Open Inspections */}
                        <li>
                            <NavLink
                                href={route('admin.inspections.index')}
                                className="flex items-center gap-3 px-4 py-3 rounded-lg
                                           text-gray-700 hover:bg-blue-50 hover:text-blue-600
                                           transition font-medium"
                            >
                                <ClipboardDocumentCheckIcon className="w-5 h-5 shrink-0" />
                                Open Inspections
                            </NavLink>
                        </li>

                        {/* Manual Inspection */}
                        <li>
                            <NavLink
                                href={route('admin.admin.inspection.create')}
                                className="flex items-center gap-3 px-4 py-3 rounded-lg
                                           text-gray-700 hover:bg-blue-50 hover:text-blue-600
                                           transition font-medium"
                            >
                                <DocumentTextIcon className="w-5 h-5 shrink-0" />
                                Manual Inspection
                            </NavLink>
                        </li>

                        {/* Establishment Monitoring */}
                        <li>
                            <NavLink
                                href={route('admin.monitoring.index')}
                                className="flex items-center gap-3 px-4 py-3 rounded-lg
                                           text-gray-700 hover:bg-blue-50 hover:text-blue-600
                                           transition font-medium"
                            >
                                <ChartBarIcon className="w-5 h-5 shrink-0" />
                                Establishment Monitoring
                            </NavLink>
                        </li>

                        {/* Renewal Monitoring */}
                        <li>
                            <NavLink
                                href={route('admin.renewal-monitoring.index')}
                                className="flex items-center gap-3 px-4 py-3 rounded-lg
                                           text-gray-700 hover:bg-blue-50 hover:text-blue-600
                                           transition font-medium"
                            >
                                <ArrowPathRoundedSquareIcon className="w-5 h-5 shrink-0" />
                                Renewals & Requirements
                            </NavLink>
                        </li>

                           <li>
                            <NavLink
                                href={route('admin.certificates.archive')}
                                className="flex items-center gap-3 px-4 py-3 rounded-lg
                                           text-gray-700 hover:bg-blue-50 hover:text-blue-600
                                           transition font-medium"
                            >
                                <ArchiveBoxIcon className="w-5 h-5 shrink-0" />
                                Certificate Archive
                            </NavLink>
                        </li>

                      

                        {/* SECTION LABEL */}
                        <li className="mt-6 px-4 text-xs font-semibold text-gray-400 uppercase tracking-wider">
                            Reports
                        </li>

                          {/* Reports */}
                        <li>
                            <NavLink
                                href={route('admin.reports.index')}
                                className="flex items-center gap-3 px-4 py-3 rounded-lg
                                           text-gray-700 hover:bg-blue-50 hover:text-blue-600
                                           transition font-medium"
                            >
                                <ClipboardDocumentListIcon className="w-5 h-5 shrink-0" />
                                Reports
                            </NavLink>
                        </li>

                        {/* Checklist Response Reports */}
                        <li>
                            <NavLink
                                href={route('admin.reports.checklist-responses')}
                                className="flex items-center gap-3 px-4 py-3 rounded-lg
                                           text-gray-700 hover:bg-blue-50 hover:text-blue-600
                                           transition font-medium"
                            >
                                <ClipboardIcon className="w-5 h-5 shrink-0" />
                                Checklist Reports
                            </NavLink>
                        </li>

                        {/* Establishment Reports */}
                        <li>
                            <NavLink
                                href={route('admin.reports.establishments')}
                                className="flex items-center gap-3 px-4 py-3 rounded-lg
                                           text-gray-700 hover:bg-blue-50 hover:text-blue-600
                                           transition font-medium"
                            >
                                <BuildingOfficeIcon className="w-5 h-5 shrink-0" />
                                Establishment Reports
                            </NavLink>
                        </li>

                        {/* Comprehensive Data Reports */}
                        <li>
                            <NavLink
                                href={route('admin.reports.comprehensive-data.page')}
                                className="flex items-center gap-3 px-4 py-3 rounded-lg
                                           text-gray-700 hover:bg-blue-50 hover:text-blue-600
                                           transition font-medium"
                            >
                                <DocumentChartBarIcon className="w-5 h-5 shrink-0" />
                                Comprehensive Data Reports
                            </NavLink>
                        </li>

                     

                    </ul>
                </nav>
            </aside>

            {/* MAIN */}
            <div
                className={`min-w-0 w-full flex-none transition-[width,transform] duration-300 ease-in-out motion-reduce:transition-none ${
                    sidebarOpen
                        ? 'lg:w-[calc(100%-16rem)] lg:translate-x-64'
                        : 'lg:translate-x-0'
                }`}
            >

                {/* TOP NAV */}
                <nav className="bg-gradient-to-r from-blue-600 to-blue-700 border-b border-blue-800 shadow-lg">
                    <div className="px-4 sm:px-6 lg:px-8">
                        <div className="flex justify-between items-center h-16">

                            {/* LEFT SIDE - Sidebar Toggle */}
                            <div className="flex items-center space-x-4">
                                <button
                                    type="button"
                                    onClick={() => setSidebarOpen(!sidebarOpen)}
                                    aria-label={sidebarOpen ? 'Hide sidebar' : 'Show sidebar'}
                                    aria-expanded={sidebarOpen}
                                    aria-controls="admin-sidebar"
                                    className="relative z-50 flex h-10 w-10 items-center justify-center rounded-lg border border-white/25 text-white transition-colors hover:bg-white/10 focus:outline-none focus:ring-2 focus:ring-white/70"
                                >
                                    <svg
                                        aria-hidden="true"
                                        className="h-5 w-5"
                                        viewBox="0 0 24 24"
                                        fill="none"
                                        xmlns="http://www.w3.org/2000/svg"
                                    >
                                        <rect x="3.75" y="4.75" width="16.5" height="14.5" rx="1.5" stroke="currentColor" strokeWidth="1.5" />
                                        <path d="M9 5v14" stroke="currentColor" strokeWidth="1.5" />
                                        {sidebarOpen && (
                                            <path d="M5.75 7h1.5v10h-1.5z" fill="currentColor" opacity=".5" />
                                        )}
                                    </svg>
                                </button>
                                
                                {/* Logo on Bottom Left */}
                                <div className="hidden sm:flex items-center space-x-3">
                                    <img src="/images/opol-logo.png" alt="OPOL Logo" className="h-8 w-auto" />
                                    <div>
                                        <p className="text-xs text-blue-100">OPOL ESTABLISHMENTS</p>
                                        <p className="text-sm font-semibold text-white">Inspection</p>
                                    </div>
                                </div>
                            </div>

                            {/* CENTER - Navigation Links */}
                            <div className="hidden lg:flex items-center justify-center flex-1 space-x-2">
                                <div className="flex items-center bg-white bg-opacity-10 backdrop-blur-sm rounded-full p-1 shadow-lg border border-white border-opacity-20">
                                    <NavLink
                                        href={route('admin.dashboard')}
                                        className={({ isActive }) => `
                                            flex items-center gap-2 px-4 py-2 text-sm font-medium rounded-full transition-all duration-300 ease-in-out
                                            ${isActive 
                                                ? 'bg-white text-blue-700 shadow-md transform scale-105' 
                                                : 'text-white hover:bg-white hover:bg-opacity-20'
                                            }
                                        `}
                                    >
                                        <HomeIcon className="h-4 w-4" />
                                        <span>Home</span>
                                    </NavLink>
                                    
                                    <div className="w-px h-6 bg-white bg-opacity-30 mx-1"></div>
                                    
                                    <NavLink
                                        href={route('admin.staffs.index')}
                                        className={({ isActive }) => `
                                            flex items-center gap-2 px-4 py-2 text-sm font-medium rounded-full transition-all duration-300 ease-in-out
                                            ${isActive 
                                                ? 'bg-white text-blue-700 shadow-md transform scale-105' 
                                                : 'text-white hover:bg-white hover:bg-opacity-20 text-white'
                                            }
                                        `}
                                    >
                                        <UserCircleIcon className="h-4 w-4" />
                                        <span>Staffs</span>
                                    </NavLink>
                                    
                                    <div className="w-px h-6 bg-white bg-opacity-30 mx-1"></div>
                                    
                                    <NavLink
                                        href={route('admin.business-types.index-page')}
                                        className={({ isActive }) => `
                                            flex items-center gap-2 px-4 py-2 text-sm font-medium rounded-full transition-all duration-300 ease-in-out
                                            ${isActive 
                                                ? 'bg-white text-blue-700 shadow-md transform scale-105' 
                                                : 'text-white hover:bg-white hover:bg-opacity-20 text-white'
                                            }
                                        `}
                                    >
                                        <RectangleStackIcon className="h-4 w-4" />
                                        <span>Business Types</span>
                                    </NavLink>
                                    
                                    <div className="w-px h-6 bg-white bg-opacity-30 mx-1"></div>
                                    
                                    <NavLink
                                        href={route('admin.establishments.index')}
                                        className={({ isActive }) => `
                                            flex items-center gap-2 px-4 py-2 text-sm font-medium rounded-full transition-all duration-300 ease-in-out
                                            ${isActive 
                                                ? 'bg-white text-blue-700 shadow-md transform scale-105' 
                                                : 'text-white hover:bg-white hover:bg-opacity-20 text-white'
                                            }
                                        `}
                                    >
                                        <BuildingOffice2Icon className="h-4 w-4" />
                                        <span>Establishments</span>
                                    </NavLink>
                                </div>
                            </div>

                            {/* RIGHT SIDE - Actions */}
                            <div className="flex items-center space-x-3">
                                {/* Categories Dropdown */}
                                <Dropdown>
                                    <Dropdown.Trigger>
                                        <button className="inline-flex items-center px-4 py-2 text-sm font-medium text-white hover:bg-white hover:bg-opacity-20 rounded-lg transition-all duration-300 ease-in-out transform hover:scale-105 shadow-md hover:shadow-lg">
                                            <Squares2X2Icon className="h-4 w-4 mr-2" />
                                            <span className="hidden sm:inline">Categories</span>
                                            <svg className="ms-2 h-4 w-4 transition-transform duration-300" fill="currentColor" viewBox="0 0 20 20">
                                                <path
                                                    fillRule="evenodd"
                                                    d="M5.293 7.293a1 1 0 011.414 0L10 10.586l3.293-3.293a1 1 0 111.414 1.414l-4 4a1 1 0 01-1.414 0l-4-4a1 1 0 010-1.414z"
                                                    clipRule="evenodd"
                                                />
                                            </svg>
                                        </button>
                                    </Dropdown.Trigger>

                                    <Dropdown.Content>
                                        <div className="py-2 rounded-xl shadow-2xl border border-gray-100 bg-white backdrop-blur-lg ring-1 ring-black ring-opacity-5">
                                            <div className="px-4 py-2 border-b border-gray-100">
                                                <p className="text-xs font-semibold text-gray-500 uppercase tracking-wider">Categories</p>
                                            </div>
                                            <div className="py-1">
                                                <Dropdown.Link href={route('admin.inspection')} className="group flex items-center px-4 py-3 text-sm text-gray-700 hover:bg-gradient-to-r hover:from-blue-50 hover:to-indigo-50 hover:text-blue-700 transition-all duration-200 ease-in-out">
                                                    <div className="flex-shrink-0 w-8 h-8 bg-gradient-to-br from-blue-500 to-blue-600 rounded-lg flex items-center justify-center mr-3 group-hover:from-blue-600 group-hover:to-blue-700 transition-all duration-200">
                                                        <Squares2X2Icon className="h-4 w-4 text-white" />
                                                    </div>
                                                    <div class="flex-1">
                                                        <p class="font-medium">Category List</p>
                                                        <p class="text-xs text-gray-500">Manage inspection categories</p>
                                                    </div>
                                                </Dropdown.Link>
                                                
                                                <Dropdown.Link href={route('admin.category.checklist')} className="group flex items-center px-4 py-3 text-sm text-gray-700 hover:bg-gradient-to-r hover:from-green-50 hover:to-emerald-50 hover:text-green-700 transition-all duration-200 ease-in-out">
                                                    <div className="flex-shrink-0 w-8 h-8 bg-gradient-to-br from-green-500 to-green-600 rounded-lg flex items-center justify-center mr-3 group-hover:from-green-600 group-hover:to-green-700 transition-all duration-200">
                                                        <ClipboardDocumentListIcon className="h-4 w-4 text-white" />
                                                    </div>
                                                    <div class="flex-1">
                                                        <p class="font-medium">Checklist</p>
                                                        <p class="text-xs text-gray-500">View category checklists</p>
                                                    </div>
                                                </Dropdown.Link>
                                                
                                                <Dropdown.Link href={route('utilities.index')} className="group flex items-center px-4 py-3 text-sm text-gray-700 hover:bg-gradient-to-r hover:from-purple-50 hover:to-pink-50 hover:text-purple-700 transition-all duration-200 ease-in-out">
                                                    <div className="flex-shrink-0 w-8 h-8 bg-gradient-to-br from-purple-500 to-purple-600 rounded-lg flex items-center justify-center mr-3 group-hover:from-purple-600 group-hover:to-purple-700 transition-all duration-200">
                                                        <WrenchScrewdriverIcon className="h-4 w-4 text-white" />
                                                    </div>
                                                    <div class="flex-1">
                                                        <p class="font-medium">Utilities</p>
                                                        <p class="text-xs text-gray-500">System utilities & tools</p>
                                                    </div>
                                                </Dropdown.Link>
                                            </div>
                                        </div>
                                    </Dropdown.Content>
                                </Dropdown>

                                {/* Notifications */}
                                <button className="p-2 rounded-lg text-white hover:bg-white hover:bg-opacity-20 transition-colors duration-200 relative">
                                    <BellIcon className="h-5 w-5" />
                                    <span className="absolute top-1 right-1 h-2 w-2 bg-red-400 rounded-full"></span>
                                </button>

                                {/* USER MENU */}
                                <Dropdown>
                                    <Dropdown.Trigger>
                                        <button className="inline-flex items-center px-4 py-2 text-sm font-medium text-white hover:bg-white hover:bg-opacity-20 rounded-lg transition-colors duration-200">
                                            <UserIcon className="h-4 w-4 mr-2" />
                                            <span className="hidden sm:inline">{user.name}</span>
                                            <svg className="ms-2 h-4 w-4" fill="currentColor" viewBox="0 0 20 20">
                                                <path
                                                    fillRule="evenodd"
                                                    d="M5.293 7.293a1 1 0 011.414 0L10 10.586l3.293-3.293a1 1 0 111.414 1.414l-4 4a1 1 0 01-1.414 0l-4-4a1 1 0 010-1.414z"
                                                    clipRule="evenodd"
                                                />
                                            </svg>
                                        </button>
                                    </Dropdown.Trigger>

                                    <Dropdown.Content>
                                        <Dropdown.Link href={route('admin.profile.edit')} className="flex items-center">
                                            <UserIcon className="h-4 w-4 mr-2" />
                                            Profile
                                        </Dropdown.Link>
                                        <Dropdown.Link href={route('logout')} method="post" as="button" className="flex items-center">
                                            <ArrowRightOnRectangleIcon className="h-4 w-4 mr-2" />
                                            Log Out
                                        </Dropdown.Link>
                                    </Dropdown.Content>
                                </Dropdown>
                            </div>
                        </div>
                    </div>
                    
                    {/* Mobile User Info Bar */}
                    <div className="sm:hidden bg-blue-800 bg-opacity-50 px-4 py-2 border-t border-blue-700">
                        <div className="flex items-center justify-between">
                            <div className="flex items-center space-x-2">
                                <img src="/images/opol-logo.png" alt="OPOL Logo" className="h-6 w-auto" />
                                <span className="text-sm text-blue-100">{user.name}</span>
                            </div>
                            <div className="flex items-center space-x-1">
                                <span className="text-xs text-blue-200">MENRO CMS</span>
                            </div>
                        </div>
                    </div>
                </nav>

                {/* HEADER */}
                {header && (
                    <header className="bg-white dark:bg-gray-800 border-b border-gray-200 dark:border-gray-700 px-6 py-4">
                        {header}
                    </header>
                )}

                {/* CONTENT */}
                <main className="p-6 bg-gray-50 dark:bg-gray-900 min-h-screen pr-6 lg:pr-8">
                    {children}
                </main>
            </div>
            <EmailVerificationSuccessModal />
        </div>
    );
}
