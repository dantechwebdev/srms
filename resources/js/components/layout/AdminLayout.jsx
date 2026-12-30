import { Link, usePage, router } from '@inertiajs/react'
import { useState } from 'react'
import SetupPrompt from '../SetupPrompt'
import ServiceStatusBanner from '../ServiceStatusBanner'

const moduleNav = (learnerLabel, moduleCode) => [
    {
        label: 'Overview',
        items: [
            { label: 'Dashboard', href: '/level-admin/dashboard', icon: HomeIcon },
            { label: 'Module Setup', href: '/level-admin/setup', icon: CheckIcon },
            { label: 'Bulk Import', href: '/admin/import', icon: DownloadIcon },
        ],
    },
    {
        label: 'People',
        items: [
            { label: learnerLabel, href: '/admin/students', icon: UsersIcon },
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
            ...(moduleCode === 'nursery'
                ? [{ label: 'Nursery Management', href: '/admin/nursery', icon: CheckIcon },
                   { label: 'Nursery Framework', href: '/admin/nursery-framework', icon: CheckIcon }]
                : []),
            ...(moduleCode === 'primary'
                ? [{ label: 'Primary Management', href: '/admin/primary', icon: CheckIcon }]
                : []),
            ...(moduleCode === 'secondary'
                ? [{ label: 'Secondary Management', href: '/admin/secondary', icon: CheckIcon },
                   { label: 'Timetable', href: '/admin/timetable', icon: CalendarIcon }]
                : []),
        ],
    },
    {
        label: 'Reports',
        items: [
            { label: 'Report Cards', href: '/admin/report-cards', icon: DocumentIcon },
            { label: 'Report Card Studio', href: '/admin/report-studio', icon: DocumentIcon },
            { label: 'Reporting Centre', href: '/admin/report-studio/centre', icon: DocumentIcon },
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
            { label: 'Administrators',   href: '/admin/administrators',    icon: UsersIcon },
            { label: 'Teacher Assignments', href: '/level-admin/teachers/assignments', icon: TeacherIcon },
            { label: 'Settings',        href: '/admin/settings',          icon: GearIcon },
            { label: 'Provider Access', href: '/admin/provider',          icon: KeyIcon },
            { label: 'Data Export',     href: '/admin/data-export',       icon: DownloadIcon },
        ],
    },
]


const teacherNav = (moduleCode) => [
    {
        label: 'Overview',
        items: [{ label: 'Dashboard', href: '/teacher/dashboard', icon: HomeIcon }],
    },
    {
        label: 'My Work',
        items: [
            { label: 'Attendance',    href: '/teacher/attendance',   icon: CheckIcon },
            { label: 'Results Entry', href: '/teacher/results',      icon: ChartIcon },
            { label: 'Report Cards',  href: '/teacher/report-cards', icon: DocumentIcon },
            { label: 'Class Reporting', href: '/teacher/reporting', icon: DocumentIcon },
            ...(moduleCode === 'nursery'
                ? [{ label: 'Nursery Workspace', href: '/teacher/nursery', icon: HomeIcon },
                   { label: 'Nursery Observations', href: '/teacher/nursery-observations', icon: CheckIcon }]
                : []),
            ...(moduleCode === 'primary'
                ? [{ label: 'Primary Workspace', href: '/teacher/primary', icon: HomeIcon }]
                : []),
            ...(moduleCode === 'secondary'
                ? [{ label: 'Secondary Workspace', href: '/teacher/secondary', icon: HomeIcon },
                   { label: 'My Timetable', href: '/teacher/timetable', icon: CalendarIcon }]
                : []),
        ],
    },
]

const studentNav = (moduleCode) => [
    {
        label: 'Overview',
        items: [
            { label: 'Dashboard', href: '/portal/dashboard', icon: HomeIcon },
            ...(moduleCode === 'secondary'
                ? [{ label: 'My Class Timetable', href: '/portal/timetable', icon: CalendarIcon }]
                : []),
        ],
    },
]

// Each role sees only links it can actually open. The server enforces access
// independently (role middleware + object-level checks); this list only
// avoids offering dead links. Guardian accounts have no self-service portal.
// A module administrator (level_admin) runs their whole level module:
// dashboard/setup in the level workspace, operations under /admin — all
// level-scoped server-side. There is no central Super Admin nav.
export default function AdminLayout({ children, title }) {
    const { auth, flash, school, module: levelModule } = usePage().props
    const NAV = auth?.user?.role === 'level_admin'
        ? moduleNav(levelModule?.learner_label_plural ?? 'Learners', levelModule?.code)
        : auth?.user?.role === 'teacher'
            ? teacherNav(levelModule?.code)
            : auth?.user?.role === 'student'
                ? studentNav(levelModule?.code)
                : []
    const schoolName = school?.name || 'School'
    const [sidebarOpen, setSidebarOpen] = useState(false)
    const currentPath = usePage().url

    const handleLogout = () => {
        router.post('/logout')
    }

    const roleLabel = { level_admin: levelModule ? `${levelModule.name} Administrator` : 'Module Administrator', teacher: 'Teacher', student: levelModule?.learner_label ?? 'Learner' }[auth?.user?.role] ?? auth?.user?.role
    const today = new Date().toLocaleDateString('en-NG', { weekday: 'short', day: 'numeric', month: 'short', year: 'numeric' })

    return (
        <div className="flex h-dvh overflow-hidden" style={{ background: 'var(--canvas)' }}>
            <a href="#main-content" className="skip-link">Skip to content</a>
            {/* Mobile overlay */}
            {sidebarOpen && (
                <div
                    className="fixed inset-0 z-20 bg-black/40 lg:hidden"
                    onClick={() => setSidebarOpen(false)}
                />
            )}

            {/* Sidebar */}
            <aside aria-label="Primary"
                style={{ background: 'linear-gradient(180deg, var(--ink-900), var(--ink-950))' }}
                className={`
                fixed inset-y-0 left-0 z-30 w-64 flex flex-col transform transition-transform duration-200
                lg:static lg:translate-x-0
                ${sidebarOpen ? 'translate-x-0' : '-translate-x-full'}
            `}>
                {/* Logo */}
                <div className="flex items-center gap-3 px-5 py-5" style={{ borderBottom: '1px solid rgb(255 255 255 / 0.08)' }}>
                    <div className="flex h-10 w-10 shrink-0 items-center justify-center overflow-hidden rounded-[10px] bg-white/10 ring-1 ring-white/15">
                        {school?.logo_url
                            ? <img src={school.logo_url} alt="" className="h-full w-full object-cover" />
                            : <span className="text-base font-bold text-white">{schoolName[0]?.toUpperCase()}</span>}
                    </div>
                    <div className="min-w-0">
                        <div className="truncate text-sm font-semibold leading-tight text-white" title={schoolName}>{schoolName}</div>
                        <div className="mt-0.5 text-[11px] font-medium uppercase tracking-[0.12em]" style={{ color: '#8fa6bd' }}>School Management</div>
                    </div>
                </div>

                {/* Nav */}
                <nav aria-label="Sections" className="flex-1 space-y-6 overflow-y-auto px-3 py-5">
                    {NAV.map((group) => (
                        <div key={group.label}>
                            <p className="sidebar-group-label">
                                {group.label}
                            </p>
                            <div className="space-y-0.5">
                                {group.items.map((item) => {
                                    const active = currentPath.startsWith(item.href)
                                    return (
                                        <Link
                                            key={item.href}
                                            href={item.href}
                                            aria-current={active ? 'page' : undefined}
                                            onClick={() => setSidebarOpen(false)}
                                            className={`sidebar-link ${active ? 'active' : ''}`}
                                        >
                                            <item.icon className="h-[18px] w-[18px] shrink-0 opacity-80" />
                                            {item.label}
                                        </Link>
                                    )
                                })}
                            </div>
                        </div>
                    ))}
                </nav>

                {/* User area */}
                <div className="px-3 py-3" style={{ borderTop: '1px solid rgb(255 255 255 / 0.08)' }}>
                    <div className="flex items-center gap-2.5 rounded-lg px-2 py-1.5">
                        <div className="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-white/10 ring-1 ring-white/15">
                            <span className="text-xs font-semibold text-white">{auth?.user?.name?.[0]?.toUpperCase()}</span>
                        </div>
                        <div className="min-w-0 flex-1">
                            <p className="truncate text-[13px] font-medium text-white">{auth?.user?.name}</p>
                            <p className="text-[11px]" style={{ color: '#8fa6bd' }}>{roleLabel}</p>
                        </div>
                        <button onClick={handleLogout} title="Sign out" aria-label="Sign out"
                            className="flex h-9 w-9 items-center justify-center rounded-lg transition-colors hover:bg-white/10"
                            style={{ color: '#b8c7d9' }}>
                            <LogoutIcon className="h-[18px] w-[18px]" />
                        </button>
                    </div>
                </div>
            </aside>

            {/* Main content */}
            <div className="flex-1 flex flex-col min-w-0 overflow-hidden">
                {/* Top bar */}
                <header className="flex h-14 shrink-0 items-center gap-3 border-b bg-white/90 px-4 backdrop-blur sm:px-6" style={{ borderColor: 'var(--line)' }}>
                    <button className="-ml-1 flex h-10 w-10 items-center justify-center rounded-lg hover:bg-slate-100 lg:hidden"
                        aria-label="Open navigation" aria-expanded={sidebarOpen}
                        onClick={() => setSidebarOpen(true)}>
                        <MenuIcon className="h-5 w-5 text-slate-600" />
                    </button>
                    <h1 className="min-w-0 flex-1 truncate text-[15px] font-semibold text-slate-900">{title}</h1>
                    <span className="badge-gray hidden sm:inline-flex">{roleLabel}</span>
                    <span className="hidden text-[13px] text-slate-500 md:inline">{today}</span>
                </header>

                {/* Flash messages */}
                {(flash?.success || flash?.error || flash?.warning) && (
                    <div className="px-4 pt-4 sm:px-6" role="status">
                        {flash.success && (
                            <div className="flex items-center gap-2 px-4 py-3 bg-green-50 border border-green-200 rounded-lg text-sm text-green-800 mb-2 whitespace-pre-line">
                                <CheckCircleIcon className="w-4 h-4 shrink-0" />
                                {flash.success}
                            </div>
                        )}
                        {flash.error && (
                            <div className="flex items-center gap-2 px-4 py-3 bg-red-50 border border-red-200 rounded-lg text-sm text-red-800 mb-2">
                                <XCircleIcon className="w-4 h-4 shrink-0" />
                                {flash.error}
                            </div>
                        )}
                        {flash.warning && (
                            <div className="flex items-center gap-2 px-4 py-3 bg-amber-50 border border-amber-200 rounded-lg text-sm text-amber-800 mb-2">
                                <WarningIcon className="w-4 h-4 shrink-0" />
                                {flash.warning}
                            </div>
                        )}
                    </div>
                )}

                {/* Page content */}
                <main id="main-content" tabIndex={-1} className="flex-1 overflow-y-auto p-4 outline-none sm:p-6">
                    <div className="mx-auto w-full max-w-[1400px]">
                    <ServiceStatusBanner className="mb-4" />
                    {children}
                    </div>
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
    return <svg className={className} fill="none" stroke="currentColor" viewBox="0 0 24 24"><path strokeLinecap="round" strokeLinejoin="round" strokeWidth={1.7} d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6" /></svg>
}
function UsersIcon({ className }) {
    return <svg className={className} fill="none" stroke="currentColor" viewBox="0 0 24 24"><path strokeLinecap="round" strokeLinejoin="round" strokeWidth={1.7} d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z" /></svg>
}
function TeacherIcon({ className }) {
    return <svg className={className} fill="none" stroke="currentColor" viewBox="0 0 24 24"><path strokeLinecap="round" strokeLinejoin="round" strokeWidth={1.7} d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z" /></svg>
}
function ClassIcon({ className }) {
    return <svg className={className} fill="none" stroke="currentColor" viewBox="0 0 24 24"><path strokeLinecap="round" strokeLinejoin="round" strokeWidth={1.7} d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4" /></svg>
}

function CalendarIcon({ className }) {
    return <svg className={className} fill="none" stroke="currentColor" viewBox="0 0 24 24"><path strokeLinecap="round" strokeLinejoin="round" strokeWidth={1.7} d="M8 2v4m8-4v4M3 10h18M5 4h14a2 2 0 012 2v14H3V6a2 2 0 012-2z" /></svg>
}

function BookIcon({ className }) {
    return <svg className={className} fill="none" stroke="currentColor" viewBox="0 0 24 24"><path strokeLinecap="round" strokeLinejoin="round" strokeWidth={1.7} d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253" /></svg>
}
function CheckIcon({ className }) {
    return <svg className={className} fill="none" stroke="currentColor" viewBox="0 0 24 24"><path strokeLinecap="round" strokeLinejoin="round" strokeWidth={1.7} d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4" /></svg>
}
function ChartIcon({ className }) {
    return <svg className={className} fill="none" stroke="currentColor" viewBox="0 0 24 24"><path strokeLinecap="round" strokeLinejoin="round" strokeWidth={1.7} d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z" /></svg>
}
function DocumentIcon({ className }) {
    return <svg className={className} fill="none" stroke="currentColor" viewBox="0 0 24 24"><path strokeLinecap="round" strokeLinejoin="round" strokeWidth={1.7} d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" /></svg>
}
function GearIcon({ className }) {
    return <svg className={className} fill="none" stroke="currentColor" viewBox="0 0 24 24"><path strokeLinecap="round" strokeLinejoin="round" strokeWidth={1.7} d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z" /><path strokeLinecap="round" strokeLinejoin="round" strokeWidth={1.7} d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" /></svg>
}
function KeyIcon({ className }) {
    return <svg className={className} fill="none" stroke="currentColor" viewBox="0 0 24 24"><path strokeLinecap="round" strokeLinejoin="round" strokeWidth={1.7} d="M15 7a2 2 0 012 2m4 0a6 6 0 01-7.743 5.743L11 17H9v2H7v2H4a1 1 0 01-1-1v-2.586a1 1 0 01.293-.707l5.964-5.964A6 6 0 1121 9z" /></svg>
}
function DownloadIcon({ className }) {
    return <svg className={className} fill="none" stroke="currentColor" viewBox="0 0 24 24"><path strokeLinecap="round" strokeLinejoin="round" strokeWidth={1.7} d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-5l-4 4m0 0l-4-4m4 4V4" /></svg>
}
function GraduateIcon({ className }) {
    return <svg className={className} fill="none" stroke="currentColor" viewBox="0 0 24 24"><path strokeLinecap="round" strokeLinejoin="round" strokeWidth={1.7} d="M12 14l9-5-9-5-9 5 9 5zm0 0l6.16-3.422a12.083 12.083 0 01.665 6.479A11.952 11.952 0 0012 20.055a11.952 11.952 0 00-6.824-2.998 12.078 12.078 0 01.665-6.479L12 14z" /></svg>
}
function BellIcon({ className }) {
    return <svg className={className} fill="none" stroke="currentColor" viewBox="0 0 24 24"><path strokeLinecap="round" strokeLinejoin="round" strokeWidth={1.7} d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9" /></svg>
}
function CashIcon({ className }) {
    return <svg className={className} fill="none" stroke="currentColor" viewBox="0 0 24 24"><path strokeLinecap="round" strokeLinejoin="round" strokeWidth={1.7} d="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z" /></svg>
}
function FolderIcon({ className }) {
    return <svg className={className} fill="none" stroke="currentColor" viewBox="0 0 24 24"><path strokeLinecap="round" strokeLinejoin="round" strokeWidth={1.7} d="M3 7a2 2 0 012-2h4l2 2h8a2 2 0 012 2v8a2 2 0 01-2 2H5a2 2 0 01-2-2V7z" /></svg>
}
function GlobeIcon({ className }) {
    return <svg className={className} fill="none" stroke="currentColor" viewBox="0 0 24 24"><path strokeLinecap="round" strokeLinejoin="round" strokeWidth={1.7} d="M3 12h18M12 3a15 15 0 010 18 15 15 0 010-18zM12 3a9 9 0 100 18 9 9 0 000-18z" /></svg>
}
function LogoutIcon({ className }) {
    return <svg className={className} fill="none" stroke="currentColor" viewBox="0 0 24 24"><path strokeLinecap="round" strokeLinejoin="round" strokeWidth={1.7} d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1" /></svg>
}
function MenuIcon({ className }) {
    return <svg className={className} fill="none" stroke="currentColor" viewBox="0 0 24 24"><path strokeLinecap="round" strokeLinejoin="round" strokeWidth={1.7} d="M4 6h16M4 12h16M4 18h16" /></svg>
}
function CheckCircleIcon({ className }) {
    return <svg className={className} fill="none" stroke="currentColor" viewBox="0 0 24 24"><path strokeLinecap="round" strokeLinejoin="round" strokeWidth={1.7} d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>
}
function XCircleIcon({ className }) {
    return <svg className={className} fill="none" stroke="currentColor" viewBox="0 0 24 24"><path strokeLinecap="round" strokeLinejoin="round" strokeWidth={1.7} d="M10 14l2-2m0 0l2-2m-2 2l-2-2m2 2l2 2m7-2a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>
}
function WarningIcon({ className }) {
    return <svg className={className} fill="none" stroke="currentColor" viewBox="0 0 24 24"><path strokeLinecap="round" strokeLinejoin="round" strokeWidth={1.7} d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" /></svg>
}
