const DAY_NAMES = { 1: 'Monday', 2: 'Tuesday', 3: 'Wednesday', 4: 'Thursday', 5: 'Friday', 6: 'Saturday', 7: 'Sunday' }

/**
 * Renders a week-by-period grid from the {weekday: [entries...]} shape
 * TimetableService::weeklyForClass / weeklyForTeacher return. Read-only by
 * default — used by both the admin builder (via renderCell, for clickable
 * cells) and the teacher's own read-only view (default rendering).
 */
export default function WeeklyGrid({ schedule, periods, renderCell, subtitleFor }) {
    return (
        <div className="overflow-x-auto">
            <table className="table">
                <thead>
                    <tr>
                        <th className="w-28">Period</th>
                        {[1, 2, 3, 4, 5].map(day => <th key={day}>{DAY_NAMES[day]}</th>)}
                    </tr>
                </thead>
                <tbody>
                    {periods.map(period => (
                        <tr key={period.id} className={period.is_break ? 'bg-slate-50' : ''}>
                            <td className="text-xs text-slate-500 font-mono whitespace-nowrap">
                                {period.name}<br />{period.start_time?.slice(0, 5)}–{period.end_time?.slice(0, 5)}
                            </td>
                            {[1, 2, 3, 4, 5].map(day => {
                                const entry = (schedule?.[day] ?? []).find(e => e.period_id === period.id || e.period?.id === period.id)
                                return (
                                    <td key={day} className="align-top p-1">
                                        {renderCell
                                            ? renderCell(entry, day, period)
                                            : entry && (
                                                <div className="rounded border border-slate-200 bg-white p-2 text-xs">
                                                    <p className="font-semibold text-slate-800">{entry.subject?.name}</p>
                                                    <p className="text-slate-500">{subtitleFor ? subtitleFor(entry) : entry.teacher?.full_name}</p>
                                                    {entry.room && <p className="text-slate-400">Room {entry.room}</p>}
                                                </div>
                                            )}
                                    </td>
                                )
                            })}
                        </tr>
                    ))}
                </tbody>
            </table>
        </div>
    )
}
