import { Head, router, useForm } from '@inertiajs/react'
import { useState } from 'react'
import AdminLayout from '../layout/AdminLayout'
import { useLabels, useLearnerTerms } from '../../hooks/useLabels'

const STATUS_OPTS = [
    { value: 'present', label: 'Present', cls: 'bg-green-100 text-green-800 border-green-300' },
    { value: 'absent',  label: 'Absent',  cls: 'bg-red-100 text-red-800 border-red-300' },
    { value: 'late',    label: 'Late',    cls: 'bg-orange-100 text-orange-800 border-orange-300' },
    { value: 'excused', label: 'Excused', cls: 'bg-blue-100 text-blue-800 border-blue-300' },
]

function StatusButton({ value, selected, onClick }) {
    const opt = STATUS_OPTS.find(o => o.value === value)
    return (
        <button
            type="button"
            onClick={onClick}
            aria-pressed={selected}
            className={`px-2.5 py-1 rounded-md text-xs font-medium border transition-all
                ${selected ? opt.cls + ' ring-1 ring-offset-1 ring-current' : 'bg-white text-slate-500 border-slate-200 hover:bg-slate-50'}`}
        >
            {opt.label}
        </button>
    )
}

/**
 * The attendance register, shared by the admin and teacher screens.
 *
 * Every URL comes from the server (`urls`), generated from named routes, so
 * a route rename fails loudly server-side instead of silently breaking a
 * hardcoded string in JavaScript. `urls.reports` is optional — teachers do
 * not get the school-wide report screen.
 */
export default function AttendanceRegister({ title, subtitle, classes, register, filters, urls, emptyClassesMessage, children }) {
    const { term: learnerTerm, terms: learnerTerms, label: learnerLabel, labels: learnerLabels } = useLearnerTerms()
    const labels = useLabels()
    const today = new Date().toISOString().split('T')[0]

    const [classId, setClassId]   = useState(filters?.classId ?? '')
    const [streamId, setStreamId] = useState(filters?.streamId ?? '')
    const [date, setDate]         = useState(filters?.date ?? today)

    const { post, processing, errors } = useForm({})

    const selectedClass     = classes.find(c => c.id === Number(classId))
    const streamsForClass   = selectedClass?.streams ?? []

    const loadRegister = () => {
        router.get(urls.load, { class_id: classId, stream_id: streamId || undefined, date }, { preserveState: false })
    }

    const initEntries = () => {
        if (!register) return {}
        const entries = {}
        register.students.forEach(s => {
            const existing = register.records[s.id]
            entries[s.id] = { status: existing?.status ?? 'present', remarks: existing?.remarks ?? '' }
        })
        return entries
    }

    const [entries, setEntries] = useState(() => initEntries())
    const [allowNonSchoolDay, setAllowNonSchoolDay] = useState(false)
    const [overrideReason, setOverrideReason] = useState('')
    const [correctionReason, setCorrectionReason] = useState('')

    const setStatus  = (id, status)  => setEntries(prev => ({ ...prev, [id]: { ...prev[id], status } }))
    const setRemarks = (id, remarks) => setEntries(prev => ({ ...prev, [id]: { ...prev[id], remarks } }))

    const markAll = (status) => {
        const updated = {}
        register.students.forEach(s => { updated[s.id] = { status, remarks: entries[s.id]?.remarks ?? '' } })
        setEntries(updated)
    }

    const handleSubmit = (e) => {
        e.preventDefault()
        post(urls.save, {
            data: {
                class_id: register.class.id, stream_id: streamId || null, date, entries,
                allow_non_school_day: allowNonSchoolDay,
                override_reason: overrideReason || null,
                correction_reason: correctionReason || null,
            },
        })
    }

    const presentCount = Object.values(entries).filter(e => e.status === 'present' || e.status === 'late').length
    const absentCount  = Object.values(entries).filter(e => e.status === 'absent').length
    const activeStream = register?.class.streams?.find(s => s.id === Number(streamId))

    return (
        <>
            <Head title={title} />
            <AdminLayout title={title}>
                <div className="space-y-5">
                    <div className="page-header">
                        <div>
                            <h2 className="page-title">Attendance Register</h2>
                            <p className="page-subtitle">{subtitle}</p>
                        </div>
                        {register && urls.reports && (
                            <a href={urls.reports} className="btn-secondary text-sm">View Reports</a>
                        )}
                    </div>

                    {classes.length === 0 && (
                        <div className="card p-6 text-sm text-slate-600">{emptyClassesMessage}</div>
                    )}

                    {classes.length > 0 && (
                        <div className="card p-4">
                            <div className="flex flex-wrap gap-3 items-end">
                                <div className="flex-1 min-w-36">
                                    <label className="label" htmlFor="att-class">{labels.class}</label>
                                    <select id="att-class" className="input" value={classId}
                                        onChange={e => { setClassId(e.target.value); setStreamId('') }}>
                                        <option value="">Select {labels.class.toLowerCase()}…</option>
                                        {classes.map(c => <option key={c.id} value={c.id}>{c.name}</option>)}
                                    </select>
                                </div>
                                {streamsForClass.length > 0 && (
                                    <div className="w-40">
                                        <label className="label" htmlFor="att-stream">{labels.stream}</label>
                                        <select id="att-stream" className="input" value={streamId} onChange={e => setStreamId(e.target.value)}>
                                            <option value="">All</option>
                                            {streamsForClass.map(s => <option key={s.id} value={s.id}>{s.name}</option>)}
                                        </select>
                                    </div>
                                )}
                                <div className="w-44">
                                    <label className="label" htmlFor="att-date">Date</label>
                                    <input id="att-date" type="date" className="input" value={date} max={today}
                                        onChange={e => setDate(e.target.value)} />
                                </div>
                                <button type="button" onClick={loadRegister} disabled={!classId} className="btn-primary mb-0.5">
                                    Load Register
                                </button>
                            </div>
                        </div>
                    )}


                    {register?.register_state === 'locked' && (
                        <div role="status" className="rounded-lg border border-amber-300 bg-amber-50 px-5 py-3 text-sm text-amber-900">
                            This register day is locked by your administrator. Changes are refused until they reopen it.
                        </div>
                    )}
                    {register?.school_closed && (
                        <div role="status" className="rounded-lg border border-amber-300 bg-amber-50 px-5 py-3 text-sm text-amber-900">
                            School is closed on this date ({register.school_closed}). Recording needs the override below with a reason.
                        </div>
                    )}
                    {register?.calendar && (
                        <div className="rounded-lg border border-slate-200 bg-white px-5 py-3 text-sm text-slate-600">
                            <span className="font-medium text-slate-800">Academic calendar: {register.calendar.term_name}</span>
                            {register.calendar.is_holiday && <p className="mt-1 text-amber-800">This date is configured as a holiday / non-school day for this level. Recording is blocked unless you tick the override below and give a reason (e.g. a special school event).</p>}
                            {register.calendar.is_midterm && <p className="mt-1 text-blue-800">This date falls within the level’s configured midterm period ({register.calendar.midterm_start_date} to {register.calendar.midterm_end_date}).</p>}
                        </div>
                    )}

                    {register && (
                        <form onSubmit={handleSubmit}>
                            <div className="card overflow-hidden">
                                <div className="flex flex-wrap items-center justify-between gap-2 px-5 py-3 bg-slate-50 border-b border-slate-200">
                                    <div>
                                        <span className="font-semibold text-slate-800">{register.class.name}</span>
                                        {activeStream && <span className="text-slate-500 ml-2">— {activeStream.name}</span>}
                                        <span className="ml-3 text-sm text-slate-500">{date}</span>
                                        {register.recorded && <span className="ml-3 badge-blue text-xs">Previously recorded — editing</span>}
                                    </div>
                                    <div className="flex items-center gap-4 text-sm">
                                        <span className="text-green-700 font-medium">{presentCount} present</span>
                                        <span className="text-red-600 font-medium">{absentCount} absent</span>
                                    </div>
                                </div>

                                <div className="flex flex-wrap items-center gap-2 px-5 py-2 border-b border-slate-100 bg-white">
                                    <span className="text-xs text-slate-500 mr-1">Mark all:</span>
                                    {STATUS_OPTS.map(opt => (
                                        <button key={opt.value} type="button" onClick={() => markAll(opt.value)}
                                            className="text-xs px-2 py-1 rounded border border-slate-200 hover:bg-slate-50 text-slate-600">
                                            {opt.label}
                                        </button>
                                    ))}
                                </div>

                                {errors.general && (
                                    <div role="alert" className="px-5 py-3 bg-red-50 border-b border-red-200 text-sm text-red-700">{errors.general}</div>
                                )}

                                {register.students.length === 0 ? (
                                    <div className="px-5 py-8 text-center text-slate-500 text-sm">No active {learnerTerms} in this {labels.class.toLowerCase()}.</div>
                                ) : (
                                    <div className="divide-y divide-slate-100">
                                        {register.students.map((student, idx) => {
                                            const entry = entries[student.id] ?? { status: 'present', remarks: '' }
                                            return (
                                                <div key={student.id} className="flex flex-wrap items-center gap-3 px-5 py-3 hover:bg-slate-50">
                                                    <span className="w-7 text-xs text-slate-400 text-right shrink-0">{idx + 1}</span>
                                                    <div className="w-48 min-w-0">
                                                        <p className="text-sm font-medium text-slate-800 truncate">{student.full_name}</p>
                                                        <p className="text-xs text-slate-400 font-mono">{student.admission_number}</p>
                                                    </div>
                                                    <div className="flex gap-1.5 flex-wrap">
                                                        {STATUS_OPTS.map(opt => (
                                                            <StatusButton key={opt.value} value={opt.value}
                                                                selected={entry.status === opt.value}
                                                                onClick={() => setStatus(student.id, opt.value)} />
                                                        ))}
                                                    </div>
                                                    <input type="text" className="input flex-1 min-w-32 text-xs py-1.5"
                                                        aria-label={`Remarks for ${student.full_name}`}
                                                        placeholder="Remarks (optional)" value={entry.remarks ?? ''}
                                                        onChange={e => setRemarks(student.id, e.target.value)} />
                                                </div>
                                            )
                                        })}
                                    </div>
                                )}

                                {(register.calendar?.is_holiday || register.school_closed) && (
                                    <div className="px-5 py-3 border-t border-amber-200 bg-amber-50 space-y-2">
                                        <label className="flex items-center gap-2 text-sm text-amber-900">
                                            <input type="checkbox" checked={allowNonSchoolDay}
                                                onChange={e => setAllowNonSchoolDay(e.target.checked)} />
                                            Record anyway — special school event on a non-school day
                                        </label>
                                        {allowNonSchoolDay && (
                                            <input type="text" className="input text-sm" placeholder="Override reason (required)"
                                                value={overrideReason} onChange={e => setOverrideReason(e.target.value)} />
                                        )}
                                        {(errors.override_reason || errors.allow_non_school_day) && (
                                            <p className="text-sm text-red-700">{errors.override_reason || errors.allow_non_school_day}</p>
                                        )}
                                    </div>
                                )}

                                {register.recorded && (
                                    <div className="px-5 py-3 border-t border-slate-100 bg-white">
                                        <label className="label" htmlFor="att-correction-reason">Reason for changes to existing entries</label>
                                        <input id="att-correction-reason" type="text" className="input text-sm"
                                            placeholder={`e.g. ${learnerLabel} arrived late and was first marked absent`}
                                            value={correctionReason} onChange={e => setCorrectionReason(e.target.value)} />
                                        <p className="mt-1 text-xs text-slate-500">Teacher changes to existing entries are queued as correction requests with the original preserved, for Level Admin approval.</p>
                                    </div>
                                )}

                                {register.students.length > 0 && (
                                    <div className="flex justify-end px-5 py-4 border-t border-slate-100 bg-slate-50">
                                        <button type="submit" disabled={processing} className="btn-primary">
                                            {processing ? 'Saving…' : register.recorded ? 'Update Attendance' : 'Save Attendance'}
                                        </button>
                                    </div>
                                )}
                            </div>
                        </form>
                    )}
                    {children}
                </div>
            </AdminLayout>
        </>
    )
}
