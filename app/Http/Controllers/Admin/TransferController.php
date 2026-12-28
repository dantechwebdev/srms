<?php

namespace App\Http\Controllers\Admin;

use App\DTO\RecordTransferDTO;
use App\Exceptions\TransferException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Transfer\RecordIncomingTransferRequest;
use App\Http\Requests\Transfer\RecordOutgoingTransferRequest;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Services\TransferService;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class TransferController extends Controller
{
    public function __construct(private readonly TransferService $transfers) {}

    public function index(): Response
    {
        return Inertia::render('Transfers/Index', [
            'students' => Student::whereNotIn('status', ['transferred', 'graduated'])
                ->orderBy('first_name')->get(['id', 'first_name', 'last_name', 'admission_number', 'class_id']),
            'classes' => SchoolClass::orderBy('name')->get(['id', 'name']),
            'transfers' => $this->transfers->recent(100),
        ]);
    }

    public function incoming(RecordIncomingTransferRequest $request): RedirectResponse
    {
        try {
            $transfer = $this->transfers->recordIncoming(RecordTransferDTO::fromRequest(array_merge($request->validated(), ['direction' => 'incoming']), $request->user()->id));
            return back()->with('success', "Incoming transfer recorded for {$transfer->student->full_name}.");
        } catch (TransferException $e) {
            return back()->withErrors(['general' => $e->getMessage()]);
        }
    }

    public function outgoing(RecordOutgoingTransferRequest $request): RedirectResponse
    {
        try {
            $transfer = $this->transfers->recordOutgoing(RecordTransferDTO::fromRequest(array_merge($request->validated(), ['direction' => 'outgoing']), $request->user()->id));
            return back()->with('success', "Outgoing transfer recorded for {$transfer->student->full_name}. The ".\App\Support\LevelModule::learnerTermForStudent($transfer->student)." is now marked as transferred.");
        } catch (TransferException $e) {
            return back()->withErrors(['general' => $e->getMessage()]);
        }
    }
}
