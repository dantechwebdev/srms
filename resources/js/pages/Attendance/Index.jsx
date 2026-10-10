import AttendanceRegister from '../../components/attendance/AttendanceRegister'

export default function AttendanceIndex({ classes, register, filters, urls }) {
    return (
        <AttendanceRegister
            title="Attendance"
            subtitle="Select a class and date to take or review attendance."
            classes={classes}
            register={register}
            filters={filters}
            urls={urls}
            emptyClassesMessage="No classes have been created yet."
        />
    )
}
