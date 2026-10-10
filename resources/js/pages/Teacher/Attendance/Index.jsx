import AttendanceRegister from '../../../components/attendance/AttendanceRegister'

export default function TeacherAttendanceIndex({ classes, register, filters, urls }) {
    return (
        <AttendanceRegister
            title="My Attendance"
            subtitle="Take the register for the classes you are class teacher of."
            classes={classes}
            register={register}
            filters={filters}
            urls={urls}
            emptyClassesMessage="You are not assigned as class teacher of any class yet. Ask an administrator to assign you."
        />
    )
}
