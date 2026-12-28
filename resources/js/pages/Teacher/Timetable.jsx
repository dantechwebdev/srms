import { Head } from '@inertiajs/react'
import AdminLayout from '../../components/layout/AdminLayout'
import WeeklyTimetable from '../../components/timetable/WeeklyTimetable'

export default function TeacherTimetable({ teacher, entries = [] }) {
    return (
        <>
            <Head title="My Timetable" />
            <AdminLayout title="My Timetable">
                <div className="space-y-5">
                    <div>
                        <p className="eyebrow">Secondary module</p>
                        <h1 className="text-xl font-semibold text-slate-900">My weekly timetable</h1>
                        <p className="mt-1 text-sm text-slate-500">
                            Lessons timetabled for {teacher?.full_name ?? 'you'} across JSS and SSS classes.
                            Your Secondary administrator manages the timetable.
                        </p>
                    </div>
                    <section className="panel overflow-hidden">
                        <WeeklyTimetable
                            entries={entries}
                            showClass
                            showTeacher={false}
                            emptyText="No lessons have been timetabled for you yet."
                        />
                    </section>
                </div>
            </AdminLayout>
        </>
    )
}
