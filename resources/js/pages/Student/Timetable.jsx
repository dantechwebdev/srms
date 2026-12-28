import { Head } from '@inertiajs/react'
import AdminLayout from '../../components/layout/AdminLayout'
import WeeklyTimetable from '../../components/timetable/WeeklyTimetable'

const SECTION_LABEL = { junior: 'Junior Secondary (JSS)', senior: 'Senior Secondary (SSS)' }

export default function StudentTimetable({ class: schoolClass, entries = [] }) {
    return (
        <>
            <Head title="My Class Timetable" />
            <AdminLayout title="My Class Timetable">
                <div className="space-y-5">
                    <div>
                        <p className="eyebrow">Secondary{SECTION_LABEL[schoolClass?.section] ? ` · ${SECTION_LABEL[schoolClass.section]}` : ''}</p>
                        <h1 className="text-xl font-semibold text-slate-900">
                            {schoolClass?.name ? `${schoolClass.name} timetable` : 'My class timetable'}
                        </h1>
                        <p className="mt-1 text-sm text-slate-500">Your class lessons for the week.</p>
                    </div>
                    <section className="panel overflow-hidden">
                        <WeeklyTimetable
                            entries={entries}
                            showClass={false}
                            showTeacher
                            emptyText="Your class timetable has not been published yet."
                        />
                    </section>
                </div>
            </AdminLayout>
        </>
    )
}
