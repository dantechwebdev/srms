import { Head, router } from '@inertiajs/react'
import AdminLayout from '../../../components/layout/AdminLayout'
import WeeklyGrid from '../../../components/timetable/WeeklyGrid'

// A fixed period list is still needed to render the grid's rows even
// though the backend only returns entries grouped by weekday — derive the
// period list straight from whatever periods appear in the schedule itself
// so this page needs no separate admin-only "list all periods" endpoint.
function periodsFromSchedule(schedule) {
    const seen = new Map()
    Object.values(schedule ?? {}).flat().forEach(entry => {
        if (entry.period && !seen.has(entry.period.id)) seen.set(entry.period.id, entry.period)
    })
    return [...seen.values()].sort((a, b) => a.sequence - b.sequence)
}

export default function TeacherTimetableIndex({ schedule, terms, filters, hasProfile }) {
    const periods = periodsFromSchedule(schedule)
    const changeTerm = (e) => router.get('/teacher/timetable', { term_id: e.target.value }, { preserveState: true })

    return (
        <>
            <Head title="My Timetable" />
            <AdminLayout title="My Timetable">
                <div className="space-y-5">
                    <div className="page-header">
                        <div>
                            <h2 className="page-title">My Timetable</h2>
                            <p className="page-subtitle">Your weekly teaching schedule across every class.</p>
                        </div>
                        <select className="input w-64" value={filters.termId ?? ''} onChange={changeTerm}>
                            {terms.map(t => <option key={t.id} value={t.id}>{t.academic_session?.name} — {t.name}</option>)}
                        </select>
                    </div>

                    {!hasProfile ? (
                        <div className="card p-6 text-sm text-slate-600">Your account is not linked to a teacher profile yet. Contact an administrator.</div>
                    ) : periods.length === 0 ? (
                        <div className="card p-6 text-sm text-slate-600">No timetable entries have been scheduled for you yet this term.</div>
                    ) : (
                        <div className="card p-4">
                            <WeeklyGrid
                                schedule={schedule}
                                periods={periods}
                                subtitleFor={(entry) => `${entry.class?.name}${entry.stream ? ' — ' + entry.stream.name : ''}`}
                            />
                        </div>
                    )}
                </div>
            </AdminLayout>
        </>
    )
}
