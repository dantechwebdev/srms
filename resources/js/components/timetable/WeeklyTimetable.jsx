/**
 * Weekly timetable display shared by the Secondary administrator grid,
 * the teacher's own timetable and the student portal class timetable.
 *
 * Wide screens get a day-column grid (rows are the distinct lesson
 * time slots); small screens get a day-by-day list so the timetable
 * stays usable in mobile portrait without horizontal scrolling.
 *
 * `showClass` / `showTeacher` choose the secondary line per lesson
 * (a class grid names the teacher, a teacher grid names the class).
 * `onSelectEntry` (admin only) makes each lesson a button for editing.
 */

const DAYS = [
    { value: 1, name: 'Monday' },
    { value: 2, name: 'Tuesday' },
    { value: 3, name: 'Wednesday' },
    { value: 4, name: 'Thursday' },
    { value: 5, name: 'Friday' },
    { value: 6, name: 'Saturday' },
]

function Lesson({ entry, showClass, showTeacher, onSelectEntry }) {
    const secondary = [
        showClass ? entry.class?.name : null,
        showTeacher ? entry.teacher?.full_name : null,
    ].filter(Boolean).join(' · ')
    const content = (
        <>
            <span className="block text-[13px] font-semibold leading-tight text-slate-900">
                {entry.subject?.name ?? 'Lesson'}
            </span>
            {secondary && <span className="mt-0.5 block text-xs leading-tight text-slate-500">{secondary}</span>}
            {entry.period_label && <span className="mt-0.5 block text-[11px] leading-tight text-slate-400">{entry.period_label}</span>}
        </>
    )
    const className = 'block w-full rounded-lg border border-slate-200 bg-slate-50 px-2.5 py-2 text-left'
    return onSelectEntry ? (
        <button type="button" onClick={() => onSelectEntry(entry)}
            aria-label={`Edit ${entry.subject?.name ?? 'lesson'} on ${entry.day_name} ${entry.start_time} to ${entry.end_time}`}
            className={`${className} transition-colors hover:border-slate-300 hover:bg-white focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-600`}>
            {content}
        </button>
    ) : (
        <div className={className}>{content}</div>
    )
}

export default function WeeklyTimetable({ entries = [], showClass = false, showTeacher = true, onSelectEntry = null, emptyText = 'No lessons timetabled yet.' }) {
    if (!entries.length) {
        return <p className="px-5 py-8 text-center text-sm text-slate-500">{emptyText}</p>
    }

    // Saturday column only when Saturday lessons exist.
    const days = DAYS.filter(day => day.value <= 5 || entries.some(e => e.day_of_week === 6))
    const slots = [...new Map(entries.map(e => [`${e.start_time}-${e.end_time}`, e])).values()]
        .sort((a, b) => a.start_time.localeCompare(b.start_time) || a.end_time.localeCompare(b.end_time))

    return (
        <>
            {/* Day list — mobile portrait */}
            <div className="space-y-4 px-4 py-4 md:hidden">
                {days.map(day => {
                    const dayEntries = entries.filter(e => e.day_of_week === day.value)
                    return (
                        <section key={day.value} aria-label={day.name}>
                            <h3 className="text-sm font-semibold text-slate-900">{day.name}</h3>
                            {dayEntries.length ? (
                                <ul className="mt-2 space-y-2">
                                    {dayEntries.map(entry => (
                                        <li key={entry.id} className="flex items-start gap-3">
                                            <span className="w-[104px] shrink-0 pt-2 text-xs font-medium tabular-nums text-slate-500">
                                                {entry.start_time}–{entry.end_time}
                                            </span>
                                            <span className="min-w-0 flex-1">
                                                <Lesson entry={entry} showClass={showClass} showTeacher={showTeacher} onSelectEntry={onSelectEntry} />
                                            </span>
                                        </li>
                                    ))}
                                </ul>
                            ) : (
                                <p className="mt-1 text-sm text-slate-400">No lessons.</p>
                            )}
                        </section>
                    )
                })}
            </div>

            {/* Weekly grid — wider screens */}
            <div className="hidden overflow-x-auto md:block">
                <table className="table min-w-[720px]">
                    <thead>
                        <tr>
                            <th className="w-[112px]">Time</th>
                            {days.map(day => <th key={day.value}>{day.name}</th>)}
                        </tr>
                    </thead>
                    <tbody>
                        {slots.map(slot => (
                            <tr key={`${slot.start_time}-${slot.end_time}`}>
                                <td className="whitespace-nowrap text-xs font-medium tabular-nums text-slate-500">
                                    {slot.start_time}–{slot.end_time}
                                </td>
                                {days.map(day => {
                                    const cell = entries.filter(e =>
                                        e.day_of_week === day.value
                                        && e.start_time === slot.start_time
                                        && e.end_time === slot.end_time)
                                    return (
                                        <td key={day.value} className="align-top">
                                            <div className="space-y-2">
                                                {cell.map(entry => (
                                                    <Lesson key={entry.id} entry={entry} showClass={showClass} showTeacher={showTeacher} onSelectEntry={onSelectEntry} />
                                                ))}
                                            </div>
                                        </td>
                                    )
                                })}
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
        </>
    )
}
