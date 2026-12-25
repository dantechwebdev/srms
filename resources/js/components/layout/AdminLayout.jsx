import { Link, usePage, router } from '@inertiajs/react'
import { useState } from 'react'
import SetupPrompt from '../SetupPrompt'

const ADMIN_NAV = [
    {
        label: 'Overview',
        items: [
            { label: 'Dashboard', href: '/admin/dashboard', icon: HomeIcon },
            { label: 'School Setup', href: '/admin/setup', icon: CheckIcon },
            { label: 'Bulk Import', href: '/admin/import', icon: DownloadIcon },
        ],
    },
    {
        label: 'People',
        items: [
            { label: 'Students',  href: '/admin/students',  icon: UsersIcon },
            { label: 'Admissions', href: '/admin/admissions', icon: UsersIcon },
            { label: 'Transfers', href: '/admin/transfers', icon: UsersIcon },
            { label: 'Teachers',  href: '/admin/teachers',  icon: TeacherIcon },
        ],
    },
    {
        label: 'Academics',
        items: [
            { label: 'Classes',    href: '/admin/classes',    icon: ClassIcon },
            { label: 'Calendar',   href: '/admin/calendar',   icon: CalendarIcon },
            { label: 'Subjects',   href: '/admin/subjects',   icon: BookIcon },
            { label: 'Attendance', href: '/admin/attendance', icon: CheckIcon },
            { label: 'Results',    href: '/admin/results',    icon: ChartIcon },
        ],
    },
    {
        label: 'Reports',
        items: [
            { label: 'Report Cards', href: '/admin/report-cards', icon: DocumentIcon },
            { label: 'PINs',         href: '/admin/pins',          icon: KeyIcon },
            { label: 'Promotions',   href: '/admin/promotions',    icon: GraduateIcon },
        ],
    },
    {
        label: 'System',
        items: [
            { label: 'Fees',            href: '/admin/fees/invoices',     icon: CashIcon },
            { label: 'Public Website',  href: '/admin/website',           icon: GlobeIcon },
            { label: 'Documents',       href: '/admin/documents',         icon: FolderIcon },
            { label: 'Announcements',   href: '/admin/cms/announcements', icon: BellIcon },
            { label: 'School Levels',    href: '/admin/school-levels',      icon: ClassIcon },
            { label: 'Settings',        href: '/admin/settings',          icon: GearIcon },
            { label: 'Provider Access', href: '/admin/provider',          icon: KeyIcon },
            { label: 'Data Export',     href: '/admin/data-export',       icon: DownloadIcon },
        ],
    },
]


const TEACHER_NAV = [
    {
        label: 'Overview',
        items: [{ label: 'Dashboard', href: '/teacher/dashboard', icon: HomeIcon }],
    },
    {
        label: 'My Work',
        items: [
            { label: 'Attendance',    href: '/teacher/attendance', icon: CheckIcon },
            { label: 'Results Entry', href: '/teacher/results',    icon: ChartIcon },
        ],
    },
]

const LEVEL_ADMIN_NAV = [
    {
        label: 'Overview',
        items: [
            { label: 'Dashboard', href: '/level-admin/dashboard', icon: HomeIcon },
            { label: 'Level Setup', href: '/level-admin/setup', icon: CheckIcon },
        ],
    },
    {
        label: 'My Level',
        items: [
            { label: 'Students', href: '/level-admin/students', icon: UsersIcon },
            { label: 'Teacher Assignments', href: '/level-admin/teachers/assignments', icon: TeacherIcon },
            { label: 'Calendar', href: '/level-admin/calendar', icon: CalendarIcon },
        ],
    },
]

const STUDENT_NAV = [
    {
        label: 'Overview',
        items: [{ label: 'Dashboard', href: '/portal/dashboard', icon: HomeIcon }],
    },
]

// Each role sees only links it can actually open. The server enforces access
// independently (role middleware + object-level checks); this list only
// avoids offering dead links. Guardian accounts have no self-service portal.
const NAV_BY_ROLE = {
    admin:       ADMIN_NAV,
    level_admin: LEVEL_ADMIN_NAV,
    teacher:     TEACHER_NAV,
    student:     STUDENT_NAV,
}

export default function AdminLayout({ children, title }) {
    const { auth, flash, school } = usePage().props
    const NAV = NAV_BY_ROLE[auth?.user?.role] ?? []
    const schoolName = school?.name || 'School'
    const [sidebarOpen, setSidebarOpen] = useState(false)
    const currentPath = usePage().url

    const handleLogout = () => {
        router.post('/logout')
    }

    return (
        <div className="srms-shell flex h-screen overflow-hidden">
            {/* Mobile overlay */}
            {sidebarOpen && (
                <div
                    className="fixed inset-0 z-20 bg-black/40 lg:hidden"
                    onClick={() => setSidebarOpen(false)}
                />
            )}

            {/* Sidebar */}
            <aside className={`
                srms-sidebar fixed inset-y-0 left-0 z-30 w-64 border-r
                flex flex-col transform transition-transform duration-200
                lg:static lg:translate-x-0
                ${sidebarOpen ? 'translate-x-0' : '-translate-x-full'}
            `}>
                {/* Logo */}
                <div className="srms-brand flex items-center gap-3 px-5 py-5 border-b">
                    <div className="srms-brand-mark w-10 h-10 rounded-xl flex items-center justify-center shrink-0 overflow-hidden">
                        {school?.logo_url ? <img src={school.logo_url} alt="" className="h-full w-full object-cover" /> : <span className="text-white font-bold text-sm">{schoolName[0]?.toUpperCase()}</span>}
                    </div>
                    <div className="min-w-0">
                        <div className="font-bold text-white text-sm leading-tight truncate" title={schoolName}>{schoolName}</div>
                        <div className="text-[11px] text-slate-400 mt-1 tracking-wide">SCHOOL MANAGEMENT</div>
                    </div>
                </div>

                {/* Nav */}
                <nav aria-label="Main navigation" className="flex-1 overflow-y-auto px-3 py-5 space-y-6">
                    {NAV.map((group) => (
                        <div key={group.label}>
                            <p className="srms-nav-label px-3 mb-2 font-bold uppercase">
                                {group.label}
                            </p>
                            <div className="space-y-0.5">
                                {group.items.map((item) => {
                                    const active = currentPath.startsWith(item.href)
                                    return (
                                        <Link
                                            key={item.href}
                                            href={item.href}
                                            className={`sidebar-link ${active ? 'active' : ''}`}
                                        >
                                            <item.icon className="w-4 h-4 shrink-0" />
                                            {item.label}
                                        </Link>
                                    )
                                })}
                            </div>
                        </div>
                    ))}
                </nav>

                {/* User area */}
                <div className="srms-user-panel px-3 py-4 border-t">
                    <div className="flex items-center gap-3 px-2 py-2 rounded-xl">
                        <div className="w-9 h-9 rounded-full bg-teal-700 flex items-center justify-center ring-2 ring-white/10">
                            <span className="text-white text-xs font-bold">
                                {auth?.user?.name?.[0]?.toUpperCase()}
                            </span>
                        </div>
                        <div className="flex-1 min-w-0">
                            <p className="text-xs font-semibold text-white truncate">{auth?.user?.name}</p>
                            <p className="text-[11px] text-slate-400 capitalize mt-0.5">{auth?.user?.role}</p>
                        </div>
                        <button
                            onClick={handleLogout}
                            title="Sign out"
                            className="text-slate-400 hover:text-slate-700 transition-colors"
                        >
                            <LogoutIcon className="w-4 h-4" />
                        </button>
                    </div>
                </div>
            </aside>

            {/* Main content */}
            <div className="flex-1 flex flex-col min-w-0 overflow-hidden">
                {/* Top bar */}
                <header className="srms-topbar min-h-16 border-b flex items-center px-5 lg:px-8 gap-4 shrink-0">
                    <button
                        className="lg:hidden p-1.5 rounded-lg hover:bg-slate-100"
                        onClick={() => setSidebarOpen(true)}
                    >
                        <MenuIcon className="w-5 h-5 text-slate-600" />
                    </button>
                    <div className="min-w-0 flex-1"><p className="text-[10px] uppercase tracking-[.16em] text-slate-400 font-bold">{schoolName}</p><h1 className="text-base font-bold text-slate-900 truncate">{title}</h1></div><span className="srms-role-pill hidden sm:inline-flex">{auth?.user?.role?.replace('_', ' ')}</span>
                </header>

                {/* Flash messages */}
                {(flash?.success || flash?.error || flash?.warning) && (
                    <div className="px-5 lg:px-8 pt-4">
                        {flash.success && (
                            <div className="srms-flash flex items-center gap-2 px-4 py-3 bg-green-50 border border-green-200 text-sm text-green-800 mb-2 whitespace-pre-line">
                                <CheckCircleIcon className="w-4 h-4 shrink-0" />
                                {flash.success}
                            </div>
                        )}
                        {flash.error && (
                            <div className="srms-flash flex items-center gap-2 px-4 py-3 bg-red-50 border border-red-200 text-sm text-red-800 mb-2">
                                <XCircleIcon className="w-4 h-4 shrink-0" />
                                {flash.error}
                            </div>
                        )}
                        {flash.warning && (
                            <div className="srms-flash flex items-center gap-2 px-4 py-3 bg-amber-50 border border-amber-200 text-sm text-amber-800 mb-2">
                                <WarningIcon className="w-4 h-4 shrink-0" />
                                {flash.warning}
                            </div>
                        )}
                    </div>
                )}

                {/* Page content */}
                <main className="srms-main flex-1 overflow-y-auto p-6">
                    {children}
                </main>

                {/* First-login setup choice (admin / level_admin, until
                    dismissed or complete; renders nothing otherwise) */}
                <SetupPrompt />
            </div>
        </div>
    )
}

// Inline SVG icons to avoid external icon dependency
function HomeIcon({ className }) {
    return <svg className={className} fill="none" stroke="currentColor" viewBox="0 0 24 24"><path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6" /></svg>
}
function UsersIcon({ className }) {
    return <svg className={className} fill="none" stroke="currentColor" viewBox="0 0 24 24"><path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z" /></svg>
}
function TeacherIcon({ className }) {
    return <svg className={className} fill="none" stroke="currentColor" viewBox="0 0 24 24"><path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z" /></svg>
}
function ClassIcon({ className }) {
    return <svg className={className} fill="none" stroke="currentColor" viewBox="0 0 24 24"><path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4" /></svg>
}

function CalendarIcon({ className }) {
    return <svg className={className} fill="none" stroke="currentColor" viewBox="0 0 24 24"><path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M8 2v4m8-4v4M3 10h18M5 4h14a2 2 0 012 2v14H3V6a2 2 0 012-2z" /></svg>
}

function BookIcon({ className }) {
    return <svg className={className} fill="none" stroke="currentColor" viewBox="0 0 24 24"><path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253" /></svg>
}
function CheckIcon({ className }) {
    return <svg className={className} fill="none" stroke="currentColor" viewBox="0 0 24 24"><path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4" /></svg>
}
function ChartIcon({ className }) {
    return <svg className={className} fill="none" stroke="currentColor" viewBox="0 0 24 24"><path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z" /></svg>
}
function DocumentIcon({ className }) {
    return <svg className={className} fill="none" stroke="currentColor" viewBox="0 0 24 24"><path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" /></svg>
}
function GearIcon({ className }) {
    return <svg className={className} fill="none" stroke="currentColor" viewBox="0 0 24 24"><path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z" /><path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" /></svg>
}
function KeyIcon({ className }) {
    return <svg className={className} fill="none" stroke="currentColor" viewBox="0 0 24 24"><path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M15 7a2 2 0 012 2m4 0a6 6 0 01-7.743 5.743L11 17H9v2H7v2H4a1 1 0 01-1-1v-2.586a1 1 0 01.293-.707l5.964-5.964A6 6 0 1121 9z" /></svg>
}
function DownloadIcon({ className }) {
    return <svg className={className} fill="none" stroke="currentColor" viewBox="0 0 24 24"><path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-5l-4 4m0 0l-4-4m4 4V4" /></svg>
}
function GraduateIcon({ className }) {
    return <svg className={className} fill="none" stroke="currentColor" viewBox="0 0 24 24"><path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M12 14l9-5-9-5-9 5 9 5zm0 0l6.16-3.422a12.083 12.083 0 01.665 6.479A11.952 11.952 0 0012 20.055a11.952 11.952 0 00-6.824-2.998 12.078 12.078 0 01.665-6.479L12 14z" /></svg>
}
function BellIcon({ className }) {
    return <svg className={className} fill="none" stroke="currentColor" viewBox="0 0 24 24"><path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9" /></svg>
}
function CashIcon({ className }) {
    return <svg className={className} fill="none" stroke="currentColor" viewBox="0 0 24 24"><path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z" /></svg>
}
function FolderIcon({ className }) {
    return <svg className={className} fill="none" stroke="currentColor" viewBox="0 0 24 24"><path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M3 7a2 2 0 012-2h4l2 2h8a2 2 0 012 2v8a2 2 0 01-2 2H5a2 2 0 01-2-2V7z" /></svg>
}
function GlobeIcon({ className }) {
    return <svg className={className} fill="none" stroke="currentColor" viewBox="0 0 24 24"><path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M3 12h18M12 3a15 15 0 010 18 15 15 0 010-18zM12 3a9 9 0 100 18 9 9 0 000-18z" /></svg>
}
function LogoutIcon({ className }) {
    return <svg className={className} fill="none" stroke="currentColor" viewBox="0 0 24 24"><path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1" /></svg>
}
function MenuIcon({ className }) {
    return <svg className={className} fill="none" stroke="currentColor" viewBox="0 0 24 24"><path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M4 6h16M4 12h16M4 18h16" /></svg>
}
function CheckCircleIcon({ className }) {
    return <svg className={className} fill="none" stroke="currentColor" viewBox="0 0 24 24"><path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>
}
function XCircleIcon({ className }) {
    return <svg className={className} fill="none" stroke="currentColor" viewBox="0 0 24 24"><path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M10 14l2-2m0 0l2-2m-2 2l-2-2m2 2l2 2m7-2a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>
}
function WarningIcon({ className }) {
    return <svg className={className} fill="none" stroke="currentColor" viewBox="0 0 24 24"><path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" /></svg>
}
