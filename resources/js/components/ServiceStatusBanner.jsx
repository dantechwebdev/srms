import { usePage } from '@inertiajs/react'

const MESSAGES = {
    renewal_due: 'Your SRMS service renewal is due. Please contact Nexora to renew.',
    grace: 'Your SRMS service is in its grace period. Please contact Nexora to renew.',
    suspended: 'Your SRMS service is suspended. You can sign in and view or export your records, but changes are paused. Your data has not been deleted — contact Nexora to restore full service.',
    archived: 'This SRMS service has been archived. Your data has not been deleted — contact Nexora about export or restoration.',
}

/**
 * Service-status notice set via the Nexora Control Center manage channel.
 * Renders nothing while the service is active.
 */
export default function ServiceStatusBanner({ className = '' }) {
    const { serviceStatus } = usePage().props
    if (!serviceStatus?.notice) return null

    const severe = serviceStatus.status === 'suspended' || serviceStatus.status === 'archived'

    return (
        <div
            role="alert"
            className={`rounded-lg border px-4 py-3 text-sm ${
                severe
                    ? 'border-red-200 bg-red-50 text-red-800'
                    : 'border-amber-200 bg-amber-50 text-amber-800'
            } ${className}`}
        >
            <p className="font-medium">{serviceStatus.label}</p>
            <p>{MESSAGES[serviceStatus.status] ?? 'Please contact Nexora about your SRMS service.'}</p>
            {serviceStatus.note && <p className="mt-1">{serviceStatus.note}</p>}
        </div>
    )
}
