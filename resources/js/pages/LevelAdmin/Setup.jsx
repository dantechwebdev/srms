import { Head, Link } from '@inertiajs/react'
import AdminLayout from '../../components/layout/AdminLayout'
import SetupStateSummary from '../../components/SetupStateSummary'
import SetupSteps from '../../components/SetupSteps'

/**
 * Level-admin setup wizard. Everything actionable here is scoped to
 * the admin's own level; central configuration is shown read-only as
 * inherited context (the server enforces the same boundary — there is
 * no endpoint here that can modify central settings or another level).
 */
export default function LevelAdminSetup({ setup }) {
    const { steps, complete, next_step, school_level, inherited } = setup

    return (
        <>
            <Head title={`${school_level.name} Setup`} />
            <AdminLayout title={`${school_level.name} Setup`}>
                <div className="space-y-6 max-w-4xl">
                    <div>
                        <h2 className="text-lg font-semibold text-slate-800">
                            {complete ? `${school_level.name} is set up 🎉` : `Set up ${school_level.name}`}
                        </h2>
                        <p className="text-sm text-slate-500 mt-1">
                            {complete
                                ? 'All required steps for your level are done. Revisit any step below to review or edit.'
                                : <>Work through the steps in order; <strong className="text-slate-700">{next_step?.label}</strong> is where to resume. Optional steps can be skipped and revisited — your dashboard is never blocked.</>}
                        </p>
                    </div>

                    <SetupStateSummary setup={setup} />

                    <section className="card p-5">
                        <div className="flex flex-wrap items-center gap-2">
                            <h3 className="font-semibold text-slate-800">Inherited from central setup</h3>
                            <span className="badge-gray">Read-only</span>
                        </div>
                        <p className="text-sm text-slate-500 mt-1">
                            Set by the Super Admin for the whole school. Your level works inside this
                            policy; ask the Super Admin to change anything here.
                        </p>
                        <dl className="mt-4 grid gap-4 sm:grid-cols-2 text-sm">
                            <div>
                                <dt className="text-xs font-semibold uppercase tracking-wider text-slate-400">School</dt>
                                <dd className="mt-1 text-slate-700">
                                    {inherited.school.name || '—'}
                                    {inherited.school.motto && <span className="text-slate-500"> · {inherited.school.motto}</span>}
                                </dd>
                            </div>
                            <div>
                                <dt className="text-xs font-semibold uppercase tracking-wider text-slate-400">Session & term</dt>
                                <dd className="mt-1 text-slate-700">
                                    {inherited.session?.name ?? 'No current session'}
                                    {inherited.term && <> · {inherited.term.name}
                                        {inherited.term.shared_start_date && inherited.term.shared_end_date
                                            ? <> ({inherited.term.shared_start_date} → {inherited.term.shared_end_date})</>
                                            : ' (shared dates not set)'}</>}
                                </dd>
                            </div>
                            <div>
                                <dt className="text-xs font-semibold uppercase tracking-wider text-slate-400">Your level calendar</dt>
                                <dd className="mt-1 text-slate-700">
                                    {inherited.calendar
                                        ? <>{inherited.calendar.start_date ?? '—'} → {inherited.calendar.end_date ?? '—'}
                                            {inherited.calendar.has_override ? ' (local override)' : ' (inherited)'}
                                            {inherited.calendar.holiday_dates?.length > 0
                                                && <> · {inherited.calendar.holiday_dates.length} holiday date(s)</>}
                                            {inherited.calendar.midterm_start_date
                                                && <> · midterm {inherited.calendar.midterm_start_date}</>}</>
                                        : 'No current term calendar.'}
                                </dd>
                            </div>
                            <div>
                                <dt className="text-xs font-semibold uppercase tracking-wider text-slate-400">Grading & fees policy</dt>
                                <dd className="mt-1 text-slate-700">
                                    {inherited.grading.scale
                                        ? <>{inherited.grading.scale} · {inherited.grading.bands} bands · pass mark {inherited.grading.pass_mark}</>
                                        : 'No active grading scale.'}
                                    <span className="block text-slate-500">{inherited.fees.policy} ({inherited.fees.structures_defined} structure(s) defined)</span>
                                </dd>
                            </div>
                        </dl>
                        <div className="mt-4">
                            <p className="text-xs font-semibold uppercase tracking-wider text-slate-400">
                                Subject catalogue for {school_level.name} ({inherited.subject_catalogue.length})
                            </p>
                            {inherited.subject_catalogue.length > 0 ? (
                                <div className="mt-2 flex flex-wrap gap-1.5">
                                    {inherited.subject_catalogue.map((subject) => (
                                        <span key={subject.id} className="badge-gray">
                                            {subject.name}{subject.section && subject.section !== 'general' ? ` (${subject.section})` : ''}
                                            {subject.is_compulsory ? ' · compulsory' : ''}
                                        </span>
                                    ))}
                                </div>
                            ) : (
                                <p className="mt-2 text-sm text-slate-500">No subjects in the central catalogue for your level yet.</p>
                            )}
                        </div>
                    </section>

                    <SetupSteps steps={steps} nextStep={next_step} skipBase="/level-admin/setup" />

                    {complete && (
                        <div className="card p-5 flex flex-wrap items-center justify-between gap-3">
                            <p className="text-sm text-slate-600">Setup complete — head to your dashboard to run the term.</p>
                            <Link href="/level-admin/dashboard" className="btn-primary text-sm">Go to dashboard</Link>
                        </div>
                    )}
                </div>
            </AdminLayout>
        </>
    )
}
