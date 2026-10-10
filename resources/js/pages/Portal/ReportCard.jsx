import { Head } from '@inertiajs/react'

export default function PortalReportCard({ html, student, session }) {
    const handlePrint = () => window.print()

    return (
        <>
            <Head title={`Report Card — ${student?.full_name}`} />

            {/* Print / nav bar (hidden on print) */}
            <div className="no-print bg-blue-700 text-white px-6 py-3 flex items-center justify-between">
                <div>
                    <p className="font-semibold text-sm">{student?.full_name}</p>
                    <p className="text-xs text-blue-200">
                        {session?.name} · {session?.term?.replace('_', ' ')} {session?.year}
                    </p>
                </div>
                <div className="flex gap-3">
                    <button
                        onClick={handlePrint}
                        className="bg-white text-blue-700 text-sm font-medium px-4 py-1.5 rounded-lg hover:bg-blue-50 transition-colors"
                    >
                        Print / Save PDF
                    </button>
                    <a
                        href="/portal/pin"
                        className="text-blue-200 hover:text-white text-sm transition-colors"
                    >
                        ← Back
                    </a>
                </div>
            </div>

            {/* Rendered report card HTML from snapshot */}
            <div
                dangerouslySetInnerHTML={{ __html: html }}
                className="report-card-container"
            />

            <style>{`
                @media print {
                    .no-print { display: none !important; }
                    body { margin: 0; padding: 0; }
                    .report-card-container { padding: 0; }
                }
                @media screen {
                    .report-card-container { padding: 20px; background: #f8fafc; min-height: 100vh; }
                }
            `}</style>
        </>
    )
}
