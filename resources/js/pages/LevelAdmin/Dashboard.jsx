import { Head, Link } from '@inertiajs/react'
import {
    ActionCenter, Announcements, AttendanceToday, Deadlines,
    ProgressBar, QuickActions, ReportProgress,
} from '../../components/dashboard/MetricSections'
import AdminLayout from '../../components/layout/AdminLayout'
import { Kpi, Panel } from '../../components/dashboard/MetricSections'
import { useLearnerTerms } from '../../hooks/useLabels'

const STAGE_BANNER = {
    beginning: 'Beginning of term — focus on readiness: classes, class teachers, subject allocations and enrolment.',
    mid: 'Mid-term — focus on attendance, teaching coverage and catching missing marks early.',
    end: 'End of term — focus on completing marks, report-card preparation and publication deadlines.',
    unknown: 'Term dates are not fully configured — set them in the academic calendar so stage guidance works.',
}

export default function LevelAdminDashboard({ schoolLevel, stats, metrics }) {
    const { term: learnerTerm, terms: learnerTerms, label: learnerLabel, labels: learnerLabels } = useLearnerTerms()
        const stage = metrics?.term_stage ?? { stage: 'unknown', label: '' }
    const readiness = metrics?.readiness
    const performance = metrics?.performance

    const sections = {
        readiness: readiness && (
            <section className="panel px-5 py-5" key="readiness">
                <div className="flex flex-wrap items-center justify-between gap-2 mb-3">
                    <h3 className="font-semibold text-slate-800">Level readiness</h3>
                    <Link href="/level-admin/setup" className="btn-primary btn-sm">Open setup wizard →</Link>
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
            <section className="panel px-5 py-5" key="assignments">
                <h3 className="panel-title mb-3">Teachers, subjects &amp; allocations</h3>
                <dl className="grid grid-cols-2 gap-3 text-sm">
                    <div><dt className="text-slate-500 text-xs">Assigned teachers</dt><dd className="font-semibold">{stats.teachers}</dd></div>
                    <div><dt className="text-slate-500 text-xs">Class-teacher assignments</dt><dd className="font-semibold">{stats.class_teacher_assignments}</dd></div>
                    <div><dt className="text-slate-500 text-xs">Subjects (this level)</dt><dd className="font-semibold">{stats.subjects}</dd></div>
                    <div><dt className="text-slate-500 text-xs">Subject allocations</dt><dd className="font-semibold">{stats.subject_allocations}</dd></div>
                </dl>
                <Link href="/level-admin/teachers/assignments" className="btn-secondary btn-sm mt-4 inline-flex">Manage teacher assignments</Link>
            </section>
        ),
        attendance: <AttendanceToday key="attendance" attendance={metrics?.attendance_today} />,
        action_center: <ActionCenter key="action_center" items={metrics?.action_center} />,
        performance: (
            <section className="panel px-5 py-5" key="performance">
                <h3 className="panel-title mb-3">Performance — current term</h3>
                {performance?.average_pct !== null && performance?.average_pct !== undefined ? (
                    <p className="text-sm text-slate-700">
                        Average score <strong>{performance.average_pct}%</strong> across {performance.results_count} entered
                        mark(s) in {performance.exam_sessions} exam session(s).
                        <span className="block text-xs text-slate-500 mt-1">One score per {learnerTerm} per exam session, normalised by each subject&apos;s max mark.</span>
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
            <AdminLayout title={`${schoolLevel.name} workspace`}>
                <div className="space-y-5">
                    <div>
                        <p className="eyebrow">Level workspace</p>
                        <h2 className="mt-1 text-[22px] font-semibold leading-tight text-slate-900">{schoolLevel.name}</h2>
                        <p className="mt-1 text-[13px] text-slate-500">
                            {metrics?.context?.session?.name ?? 'No current session'}
                            {metrics?.context?.term?.name ? ` · ${metrics.context.term.name}` : ''}
                            {metrics?.context?.term?.start_date ? ` · ${metrics.context.term.start_date} to ${metrics.context.term.end_date}` : ''}
                            {' '}· Data shown here is limited to {schoolLevel.name}.
                        </p>
                    </div>

                    <div className="panel px-5 py-5" style={{ borderColor: '#b9ccf5', background: 'linear-gradient(180deg,#fbfcff,#f2f6fe)' }}>
                        <div className="flex flex-wrap items-center justify-between gap-4">
                            <div className="min-w-0">
                                <p className="panel-title">{stage.label || 'Term stage'}</p>
                                <p className="mt-1 text-sm text-slate-600">{STAGE_BANNER[stage.stage] ?? STAGE_BANNER.unknown}</p>
                                {stage.percent_elapsed !== null && stage.percent_elapsed !== undefined && (
                                    <div className="mt-3 max-w-md">
                                        <ProgressBar percent={stage.percent_elapsed}
                                            label={`${stage.percent_elapsed}% of term elapsed · ${stage.days_remaining} day(s) remaining`} />
                                    </div>
                                )}
                            </div>
                            <Link href="/level-admin/setup" className="btn-primary btn-sm shrink-0">Level setup wizard →</Link>
                        </div>
                    </div>

                    <div className="kpi-strip grid-cols-2 xl:grid-cols-4">
                        <Kpi label={`Active ${learnerTerms}`} value={stats.students} href="/level-admin/students"
                            sub={stats.students_unplaced ? `${stats.students_unplaced} unplaced` : 'all placed'}
                            tone={stats.students_unplaced ? 'warn' : undefined} />
                        <Kpi label="Classes" value={stats.classes_active} sub={`${stats.streams} stream(s)`} />
                        <Kpi label="Assigned teachers" value={stats.teachers} href="/level-admin/teachers/assignments"
                            sub={`${stats.class_teacher_assignments} class-teacher role(s)`} />
                        <Kpi label="Subjects" value={stats.subjects} sub={`${stats.subject_allocations} allocation(s)`} />
                    </div>

                    {/* Section order follows term stage (beginning/mid/end). */}
                    <div className="grid gap-5 lg:grid-cols-2">
                        {order.map(key => sections[key]).filter(Boolean)}
                    </div>

                    <Announcements items={metrics?.announcements} />
                    <QuickActions actions={metrics?.quick_actions} />

                    <Panel title="Level boundaries">
                        <p className="max-w-3xl text-sm leading-6 text-slate-600">
                            You manage day-to-day operations within {schoolLevel.name}. School-wide records and level
                            transfers are handled inside this module.
                        </p>
                    </Panel>
                </div>
            </AdminLayout>
        </>
    )
}
