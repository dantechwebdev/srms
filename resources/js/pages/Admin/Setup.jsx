import { Head, Link } from '@inertiajs/react'
import AdminLayout from '../../components/layout/AdminLayout'
import SetupStateSummary from '../../components/SetupStateSummary'
import SetupSteps from '../../components/SetupSteps'

const CHECK_LABELS = {
    classes: 'Classes',
    subjects: 'Subjects',
    subjects_allocated: 'Subjects allocated',
    students_placed: 'Students placed',
    class_teachers: 'Class teachers',
    subject_teachers: 'Subject teachers',
    calendar: 'Calendar',
    level_admin: 'Level admin',
}

export default function Setup({ setup }) {
    const { steps, complete, next_step, levels_readiness } = setup

    return (
        <>
            <Head title="School Setup" />
            <AdminLayout title="School Setup">
                <div className="space-y-6 max-w-4xl">
                    <div>
                        <h2 className="text-lg font-semibold text-slate-800">
                            {complete ? 'Your school is set up 🎉' : 'Get your school running'}
                        </h2>
                        <p className="text-sm text-slate-500 mt-1">
                            {complete
                                ? 'All required setup steps are done. Revisit any step below to review or edit — setup, term readiness and session state are tracked separately.'
                                : <>Work through the steps in order; <strong className="text-slate-700">{next_step?.label}</strong> is where to resume. Optional steps can be skipped and revisited any time — the dashboard is never blocked.</>}
                        </p>
                    </div>

                    <SetupStateSummary setup={setup} />

                    <SetupSteps steps={steps} nextStep={next_step} skipBase="/admin/setup" />

                    {levels_readiness?.length > 0 && (
                        <section className="card p-5">
                            <h3 className="font-semibold text-slate-800">Readiness by level</h3>
                            <p className="text-sm text-slate-500 mt-1">
                                Whole-school commissioning, broken down per level. A level is ready when its
                                classes, subjects, allocations, placements and class teachers are in place.
                            </p>
                            <div className="mt-4 space-y-4">
                                {levels_readiness.map((level) => (
                                    <div key={level.id} className="rounded-lg border border-slate-200 p-4">
                                        <div className="flex flex-wrap items-center gap-2">
                                            <h4 className="font-semibold text-slate-800">{level.name}</h4>
                                            {level.is_active
                                                ? <span className={level.ready ? 'badge-green' : 'badge-orange'}>{level.ready ? 'Ready' : 'Not ready'}</span>
                                                : <span className="badge-gray">Inactive</span>}
                                            {level.sections?.length > 0 && (
                                                <span className="badge-gray">{level.sections.join(' · ')}</span>
                                            )}
                                            <span className="ml-auto text-sm font-semibold text-slate-700">{level.readiness_percent}%</span>
                                        </div>
                                        <div className="mt-2 h-2 overflow-hidden rounded-full bg-slate-100">
                                            <div className={`h-full rounded-full ${level.ready ? 'bg-green-600' : 'bg-blue-700'}`}
                                                style={{ width: `${level.readiness_percent}%` }} />
                                        </div>
                                        <p className="mt-2 text-xs text-slate-500">
                                            {level.counts.classes} classes · {level.counts.streams} streams ·{' '}
                                            {level.counts.students_placed}/{level.counts.students} students placed ·{' '}
                                            {level.counts.subjects} subjects ({level.counts.subjects_allocated} allocated) ·{' '}
                                            {level.counts.classes_with_class_teacher}/{level.counts.classes} class teachers ·{' '}
                                            {level.counts.subject_assignments} subject assignments ·{' '}
                                            {level.counts.level_admins} level admin(s)
                                            {level.calendar_override ? ' · local calendar override' : ' · inherits shared calendar'}
                                        </p>
                                        <div className="mt-2 flex flex-wrap gap-1.5">
                                            {Object.entries(level.checks).map(([key, done]) => (
                                                <span key={key} className={done ? 'badge-green' : 'badge-gray'}>
                                                    {done ? '✓ ' : ''}{CHECK_LABELS[key] ?? key}
                                                </span>
                                            ))}
                                        </div>
                                    </div>
                                ))}
                            </div>
                        </section>
                    )}

                    {complete && (
                        <div className="card p-5 flex flex-wrap items-center justify-between gap-3">
                            <p className="text-sm text-slate-600">Setup complete — head to the dashboard to run the term.</p>
                            <Link href="/admin/dashboard" className="btn-primary text-sm">Go to dashboard</Link>
                        </div>
                    )}
                </div>
            </AdminLayout>
        </>
    )
}
