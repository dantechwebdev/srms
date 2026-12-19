import { Head, Link, router, useForm } from '@inertiajs/react'
import AdminLayout from '../../components/layout/AdminLayout'


function SharedTermDates({ term }) {
    const { data, setData, put, processing, errors } = useForm({
        start_date: term.start_date ?? '',
        end_date: term.end_date ?? '',
    })

    const submit = e => {
        e.preventDefault()
        put('/admin/calendar/terms/' + term.id)
    }

    return (
        <section className="card p-5 space-y-3">
            <div>
                <h3 className="font-semibold text-slate-900">Shared term dates</h3>
                <p className="mt-1 text-sm text-slate-500">These are the default dates for every active school level. A level-specific override remains in place until you clear it.</p>
            </div>
            <form onSubmit={submit} className="grid gap-3 sm:grid-cols-3 sm:items-end">
                <div>
                    <label className="label">Shared start date</label>
                    <input type="date" className="input" value={data.start_date} onChange={e => setData('start_date', e.target.value)} />
                    {errors.start_date && <p className="form-error">{errors.start_date}</p>}
                </div>
                <div>
                    <label className="label">Shared end date</label>
                    <input type="date" className="input" value={data.end_date} onChange={e => setData('end_date', e.target.value)} />
                    {errors.end_date && <p className="form-error">{errors.end_date}</p>}
                </div>
                <button className="btn-primary" disabled={processing}>{processing ? 'Saving…' : 'Save shared dates'}</button>
            </form>
        </section>
    )
}

function CalendarLevelCard({ calendar }) {
    const { data, setData, put, processing, errors, transform } = useForm({
        override_start: calendar.start_date_overridden,
        override_end: calendar.end_date_overridden,
        start_date: calendar.start_date ?? '',
        end_date: calendar.end_date ?? '',
        holiday_dates_text: (calendar.holiday_dates ?? []).join('\n'),
        midterm_start_date: calendar.midterm_start_date ?? '',
        midterm_end_date: calendar.midterm_end_date ?? '',
        notes: calendar.notes ?? '',
    })

    const submit = e => {
        e.preventDefault()
        transform(values => ({
            start_date: values.override_start ? values.start_date : null,
            end_date: values.override_end ? values.end_date : null,
            holiday_dates: values.holiday_dates_text.split(/\r?\n/).map(date => date.trim()).filter(Boolean),
            midterm_start_date: values.midterm_start_date || null,
            midterm_end_date: values.midterm_end_date || null,
            notes: values.notes || null,
        })).put('/admin/calendar/' + calendar.term_id + '/' + calendar.school_level_id)
    }

    return (
        <section className="card space-y-4 p-6">
            <div className="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h3 className="font-semibold text-slate-900">{calendar.school_level_name}</h3>
                    <p className="mt-1 text-xs text-slate-500">Shared dates: {calendar.shared_start_date ?? 'Not set'} → {calendar.shared_end_date ?? 'Not set'}</p>
                </div>
                <span className={calendar.has_override ? 'badge-blue' : 'badge-gray'}>{calendar.has_override ? 'Level calendar customized' : 'Inheriting shared dates'}</span>
            </div>

            <form onSubmit={submit} className="space-y-4">
                <div className="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label className="flex items-center gap-2 text-sm font-medium text-slate-700">
                            <input type="checkbox" checked={data.override_start} onChange={e => setData('override_start', e.target.checked)} />
                            Override term start date
                        </label>
                        <input type="date" className="input mt-2" value={data.start_date} disabled={!data.override_start} onChange={e => setData('start_date', e.target.value)} />
                        {errors.start_date && <p className="form-error">{errors.start_date}</p>}
                        {!data.override_start && <p className="mt-1 text-xs text-slate-500">Using shared start date: {calendar.shared_start_date ?? 'Not configured'}</p>}
                    </div>
                    <div>
                        <label className="flex items-center gap-2 text-sm font-medium text-slate-700">
                            <input type="checkbox" checked={data.override_end} onChange={e => setData('override_end', e.target.checked)} />
                            Override term end date
                        </label>
                        <input type="date" className="input mt-2" value={data.end_date} disabled={!data.override_end} onChange={e => setData('end_date', e.target.value)} />
                        {errors.end_date && <p className="form-error">{errors.end_date}</p>}
                        {!data.override_end && <p className="mt-1 text-xs text-slate-500">Using shared end date: {calendar.shared_end_date ?? 'Not configured'}</p>}
                    </div>
                </div>

                <div className="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label className="label">Midterm starts (level-specific)</label>
                        <input type="date" className="input" value={data.midterm_start_date} onChange={e => setData('midterm_start_date', e.target.value)} />
                        {errors.midterm_start_date && <p className="form-error">{errors.midterm_start_date}</p>}
                    </div>
                    <div>
                        <label className="label">Midterm ends (level-specific)</label>
                        <input type="date" className="input" value={data.midterm_end_date} onChange={e => setData('midterm_end_date', e.target.value)} />
                        {errors.midterm_end_date && <p className="form-error">{errors.midterm_end_date}</p>}
                    </div>
                </div>

                <div>
                    <label className="label">Holidays / non-school days (one date per line)</label>
                    <textarea className="input min-h-28" value={data.holiday_dates_text} onChange={e => setData('holiday_dates_text', e.target.value)} placeholder="2026-10-01&#10;2026-10-02" />
                    {errors.holiday_dates && <p className="form-error">{errors.holiday_dates}</p>}
                    {errors['holiday_dates.0'] && <p className="form-error">{errors['holiday_dates.0']}</p>}
                    <p className="mt-1 text-xs text-slate-500">These dates apply only to {calendar.school_level_name}.</p>
                </div>

                <div>
                    <label className="label">Calendar notes (optional)</label>
                    <textarea className="input min-h-20" value={data.notes} onChange={e => setData('notes', e.target.value)} maxLength={1000} />
                    {errors.notes && <p className="form-error">{errors.notes}</p>}
                </div>

                <div className="flex justify-end">
                    <button className="btn-primary" disabled={processing}>{processing ? 'Saving…' : 'Save ' + calendar.school_level_name + ' calendar'}</button>
                </div>
            </form>
        </section>
    )
}

export default function CalendarIndex({ session, terms = [], selectedTerm, calendars = [] }) {
    const chooseTerm = e => router.get('/admin/calendar', { term_id: e.target.value }, { preserveState: false, replace: true })

    return (
        <>
            <Head title="Academic Calendar" />
            <AdminLayout title="Academic Calendar">
                <div className="space-y-5">
                    <div className="page-header">
                        <div>
                            <h2 className="page-title">Academic Calendar</h2>
                            <p className="page-subtitle">Shared term dates flow to every school level. Override a date only where that level needs a different schedule; untick it later to restore inheritance.</p>
                        </div>
                        <span className="badge-blue">{session?.name ?? 'No current session'}</span>
                    </div>

                    {!session && <div className="rounded-lg border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">Set up an academic session and terms before configuring level calendars.</div>}

                    <section className="card p-5">
                        <label className="label" htmlFor="term-select">Select term</label>
                        <select id="term-select" className="input max-w-sm" value={selectedTerm?.id ?? ''} onChange={chooseTerm} disabled={!terms.length}>
                            {terms.map(term => <option key={term.id} value={term.id}>{term.sequence}. {term.name}</option>)}
                        </select>
                        </section>

                    {selectedTerm && <SharedTermDates key={selectedTerm.id} term={selectedTerm} />}

                    {calendars.length ? (
                        <div className="grid gap-5 xl:grid-cols-2">
                            {calendars.map(calendar => <CalendarLevelCard key={calendar.school_level_id} calendar={calendar} />)}
                        </div>
                    ) : <div className="card p-6 text-sm text-slate-500">No terms are configured for the current academic session.</div>}
                </div>
            </AdminLayout>
        </>
    )
}
