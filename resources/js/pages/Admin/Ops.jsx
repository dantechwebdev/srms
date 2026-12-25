import { Head } from '@inertiajs/react'
import AdminLayout from '../../components/layout/AdminLayout'
import OpsQueue from '../../components/ops/OpsQueue'

export default function AdminOps(props) {
    return (
        <>
            <Head title="Teacher Operations Review" />
            <AdminLayout title="Teacher Operations Review">
                <div className="space-y-5">
                    <div className="page-header">
                        <div>
                            <h2 className="page-title">Teacher Operations Review</h2>
                            <p className="page-subtitle">Attendance corrections, class issues, submitted marks and report-card preparations across the whole school.</p>
                        </div>
                    </div>
                    <OpsQueue {...props} />
                </div>
            </AdminLayout>
        </>
    )
}
