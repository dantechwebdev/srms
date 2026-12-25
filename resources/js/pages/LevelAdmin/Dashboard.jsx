import { Head, Link, usePage } from '@inertiajs/react'
import {
    ActionCenter, Announcements, AttendanceToday, Deadlines,
    ProgressBar, QuickActions, ReportProgress,
} from '../../components/dashboard/MetricSections'
import SetupPrompt from '../../components/SetupPrompt'
import GuidanceCard from '../../components/dashboard/GuidanceCard'

const STAGE_BANNER = {
    beginning: 'Beginning of term — focus on readiness: classes, class teachers, subject allocations and enrolment.',
    mid: 'Mid-term — focus on attendance, teaching coverage and catching missing marks early.',
    end: 'End of term — focus on completing marks, report-card preparation and publication deadlines.',
    unknown: 'Term dates are not fully configured — set them in the academic calendar so stage guidance works.',
}

export default function LevelAdminDashboard({ schoolLevel, stats, metrics }) {
    const { auth } = usePage().props
    const stage = metrics?.term_stage ?? { stage: 'unknown', label: '' }
    const readiness = metrics?.readiness
    const performance = metrics?.performance

    const sections = {
        readiness: readiness && (
            <section className="card p-5" key="readiness">
                <div className="flex flex-wrap items-center justify-between gap-2 mb-3">
                    <h3 className="font-semibold text-slate-800">Level readiness</h3>
                    <Link href="/level-admin/setup" className="btn-primary text-sm">Open setup wizard →</Link>
                </div>
                <ProgressBar percent={readiness.percent} label="Setup complete" />
                <ul className="mt-3 space-y-1.5 text-sm">
                    {readiness.steps.map(step => (
                        <li key={step.key} className="flex flex-wrap items-center gap-2">
                            <span className={step.done ? 'text-green-600' : 'text-amber-600'}>{step.done ? '✓' : '●'}</span>
                            <Link href={step.href} className="text-slate-700 hover:text-blue-700 hover:underline">{step.label}</Link>
                            <span className="text-slate-400 text-xs">{step.detail}</span>
                        </li>
                    ))}
                </ul>
            </section>
        ),
        assignments: (
            <section className="card p-5" key="assignments">
                <h3 className="font-semibold text-slate-800 mb-3">Teachers, subjects &amp; allocations</h3>
                <dl className="grid grid-cols-2 gap-3 text-sm">
                    <div><dt className="text-slate-500 text-xs">Assigned teachers</dt><dd className="font-semibold">{stats.teachers}</dd></div>
                    <div><dt className="text-slate-500 text-xs">Class-teacher assignments</dt><dd className="font-semibold">{stats.class_teacher_assignments}</dd></div>
                    <div><dt className="text-slate-500 text-xs">Subjects (this level)</dt><dd className="font-semibold">{stats.subjects}</dd></div>
                    <div><dt className="text-slate-500 text-xs">Subject allocations</dt><dd className="font-semibold">{stats.subject_allocations}</dd></div>
                </dl>
                <Link href="/level-admin/teachers/assignments" className="btn-secondary text-sm mt-4 inline-block">Manage teacher assignments</Link>
            </section>
        ),
        attendance: <AttendanceToday key="attendance" attendance={metrics?.attendance_today} />,
        action_center: <ActionCenter key="action_center" items={metrics?.action_center} />,
        performance: (
            <section className="card p-5" key="performance">
                <h3 className="font-semibold text-slate-800 mb-3">Performance — current term</h3>
                {performance?.average_pct !== null && performance?.average_pct !== undefined ? (
                    <p className="text-sm text-slate-700">
                        Average score <strong>{performance.average_pct}%</strong> across {performance.results_count} entered
                        mark(s) in {performance.exam_sessions} exam session(s).
                        <span className="block text-xs text-slate-500 mt-1">One score per student per exam session, normalised by each subject&apos;s max mark.</span>
                    </p>
                ) : <p className="text-sm text-slate-500">No marks entered yet for current-term exam sessions in this level.</p>}
            </section>
        ),
        report_progress: <ReportProgress key="report_progress" report={metrics?.report_progress} />,
        deadlines: <Deadlines key="deadlines" items={metrics?.deadlines} />,
    }
    const order = metrics?.emphasis ?? Object.keys(sections)

    return (
        <>
            <Head title={`${schoolLevel.name} Workspace`} />
            <SetupPrompt />
            <div className="min-h-screen bg-slate-50">
                <header className="border-b border-slate-200 bg-white">
                    <div className="mx-auto flex max-w-6xl items-center justify-between px-5 py-4">
                        <div>
                            <p className="text-xs font-semibold uppercase tracking-wider text-slate-500">SRMS · Level workspace</p>
                            <h1 className="mt-1 text-xl font-semibold text-slate-900">{schoolLevel.name}</h1>
                        </div>
                        <div className="flex items-center gap-4">
                            <span className="hidden text-sm text-slate-600 sm:inline">{auth?.user?.name}</span>
                            <Link href="/logout" method="post" as="button" className="text-sm font-medium text-slate-600 hover:text-slate-900">
                                Sign out
                            </Link>
                        </div>
                    </div>
                </header>

                <main className="mx-auto max-w-6xl px-5 py-8 space-y-5">
                    <div>
                        <p className="text-sm text-slate-500">
                            {metrics?.context?.session?.name ?? 'No current session'}
                            {metrics?.context?.term?.name ? ` · ${metrics.context.term.name}` : ''}
                            {metrics?.context?.term?.start_date ? ` · ${metrics.context.term.start_date} to ${metrics.context.term.end_date}` : ''}
                            {' '}· Data shown here is limited to {schoolLevel.name}.
                        </p>
                        <h2 className="mt-2 text-2xl font-semibold text-slate-900">Workspace overview</h2>
                    </div>

                    <div className="card p-5 border-2 border-blue-600 bg-blue-50">
                        <div className="flex flex-wrap items-center justify-between gap-3">
                            <div>
                                <p className="font-semibold text-slate-800">{stage.label || 'Term stage'}</p>
                                <p className="text-sm text-slate-600 mt-1">{STAGE_BANNER[stage.stage] ?? STAGE_BANNER.unknown}</p>
                                {stage.percent_elapsed !== null && stage.percent_elapsed !== undefined && (
                                    <p className="text-xs text-slate-500 mt-1">{stage.percent_elapsed}% of term elapsed · {stage.days_remaining} day(s) remaining</p>
                                )}
                            </div>
                            <Link href="/level-admin/setup" className="btn-primary text-sm shrink-0">Level setup wizard →</Link>
                        </div>
                    </div>

                    <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                        {[
                            ['Active students', stats.students, stats.students_unplaced ? `${stats.students_unplaced} unplaced` : 'all placed'],
                            ['Classes', stats.classes_active, `${stats.streams} stream(s)`],
                            ['Assigned teachers', stats.teachers, `${stats.class_teacher_assignments} class-teacher role(s)`],
                            ['Subjects', stats.subjects, `${stats.subject_allocations} allocation(s)`],
                        ].map(([label, value, sub]) => (
                            <section key={label} className="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                                <p className="text-sm text-slate-500">{label}</p>
                                <p className="mt-2 text-3xl font-semibold text-slate-900">{value ?? 0}</p>
                                <p className="text-xs text-slate-400 mt-1">{sub}</p>
                            </section>
                        ))}
                    </div>

                    <GuidanceCard items={metrics?.action_center ?? []} stage={stage.label || STAGE_BANNER[stage.stage]} title={`Next priority for ${schoolLevel.name}`} />

                    {/* Section order follows term stage (beginning/mid/end). */}
                    <div className="grid gap-5 lg:grid-cols-2">
                        {order.map(key => sections[key]).filter(Boolean)}
                    </div>

                    <Announcements items={metrics?.announcements} />
                    <QuickActions actions={metrics?.quick_actions} />

                    <section className="rounded-xl border border-slate-200 bg-white p-6">
                        <h3 className="font-semibold text-slate-900">Level boundaries</h3>
                        <p className="mt-2 max-w-3xl text-sm leading-6 text-slate-600">
                            You manage day-to-day operations within {schoolLevel.name}. School-wide records and level
                            transfers remain under Super Admin control.
                        </p>
                    </section>
                </main>
            </div>
        </>
    )
}
