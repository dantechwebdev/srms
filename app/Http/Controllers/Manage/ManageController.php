<?php

namespace App\Http\Controllers\Manage;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Manage\ManageService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Nexora Control Center management endpoints. Every route sits behind
 * AuthenticateManageRequest (HMAC-signed, operator-identified) and every
 * action — success or business-rule rejection — is audit-logged in this
 * instance. Contract: docs/NEXORA-MANAGE-API.md.
 */
class ManageController extends Controller
{
    public function __construct(private readonly ManageService $manage) {}

    public function health(Request $request): JsonResponse
    {
        $health = $this->manage->health();
        $this->manage->audit($this->operator($request), 'health.read', 'success');

        return response()->json($health);
    }

    public function issueBootstrap(Request $request): JsonResponse
    {
        $operator = $this->operator($request);
        $data = $this->validateJson($request, [
            'email' => ['nullable', 'email', 'max:255'],
            'name' => ['nullable', 'string', 'max:255'],
        ], $operator, 'admins.bootstrap.issue');

        try {
            ['user' => $user, 'temp_password' => $tempPassword] = $this->manage->issueBootstrap(
                $data['email'] ?? null,
                $data['name'] ?? null,
            );
        } catch (ValidationException $e) {
            return $this->rejected($operator, 'admins.bootstrap.issue', $e);
        }

        $this->manage->audit($operator, 'admins.bootstrap.issue', 'success', 'user', $user->id, [
            'email' => $user->email,
            'login_id' => $user->login_id,
        ]);

        return response()->json([
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'login_id' => $user->login_id,
            'temp_password' => $tempPassword,
            'bootstrap' => true,
        ], 201);
    }

    public function resetBootstrap(Request $request, int $id): JsonResponse
    {
        $operator = $this->operator($request);
        $user = User::find($id);
        if (! $user) {
            $this->manage->audit($operator, 'admins.reset_bootstrap', 'rejected', 'user', $id, ['reason' => 'not_found']);

            return $this->error(404, 'not_found', 'Administrator account not found.');
        }

        try {
            ['user' => $user, 'temp_password' => $tempPassword] = $this->manage->resetAdminToBootstrap($user);
        } catch (ValidationException $e) {
            return $this->rejected($operator, 'admins.reset_bootstrap', $e, 'user', $id);
        }

        $this->manage->audit($operator, 'admins.reset_bootstrap', 'success', 'user', $user->id, [
            'email' => $user->email,
        ]);

        return response()->json([
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'login_id' => $user->login_id,
            'temp_password' => $tempPassword,
            'bootstrap' => true,
            'level' => null,
        ]);
    }

    public function deleteAdmin(Request $request, int $id): JsonResponse
    {
        $operator = $this->operator($request);
        $user = User::find($id);
        if (! $user) {
            $this->manage->audit($operator, 'admins.delete', 'rejected', 'user', $id, ['reason' => 'not_found']);

            return $this->error(404, 'not_found', 'Administrator account not found.');
        }

        $summary = ['email' => $user->email, 'login_id' => $user->login_id, 'level_id' => $user->school_level_id];

        try {
            $this->manage->deleteAdmin($user);
        } catch (ValidationException $e) {
            return $this->rejected($operator, 'admins.delete', $e, 'user', $id);
        }

        $this->manage->audit($operator, 'admins.delete', 'success', 'user', $id, $summary);

        return response()->json(['id' => $id, 'deleted' => true]);
    }

    public function resetModule(Request $request, string $level): JsonResponse
    {
        return $this->wipeModule($request, $level, 'reset');
    }

    public function deleteModule(Request $request, string $level): JsonResponse
    {
        return $this->wipeModule($request, $level, 'delete');
    }

    public function updateServiceStatus(Request $request): JsonResponse
    {
        $operator = $this->operator($request);
        $data = $this->validateJson($request, [
            'status' => ['required', 'string', 'in:active,renewal_due,grace,grace_period,suspended,archived'],
            'note' => ['nullable', 'string', 'max:500'],
        ], $operator, 'service_status.set');

        $status = ManageService::statusFromContract($data['status']);
        $this->manage->applyServiceStatus($status, $data['note'] ?? null);
        $this->manage->audit($operator, 'service_status.set', 'success', 'installation', null, [
            'status' => ManageService::contractStatus($status),
        ]);

        return response()->json(['service_status' => ManageService::contractStatus($status)]);
    }

    public function setEntitlements(Request $request): JsonResponse
    {
        $operator = $this->operator($request);
        $data = $this->validateJson($request, [
            'plan' => ['nullable', 'string', 'max:100'],
            'features' => ['nullable', 'array'],
        ], $operator, 'entitlements.set');

        $entitlements = $this->manage->setEntitlements($data['plan'] ?? null, $data['features'] ?? []);
        $this->manage->audit($operator, 'entitlements.set', 'success', 'installation', null, [
            'plan' => $entitlements['plan'],
            'feature_keys' => array_keys($entitlements['features']),
        ]);

        return response()->json(['entitlements' => $entitlements]);
    }

    private function wipeModule(Request $request, string $level, string $mode): JsonResponse
    {
        $operator = $this->operator($request);
        $action = 'modules.'.$mode;

        try {
            $result = $this->manage->wipeModule(strtolower($level), $mode);
        } catch (ValidationException $e) {
            return $this->rejected($operator, $action, $e, 'module', $level);
        }

        $this->manage->audit($operator, $action, 'success', 'module', $level, [
            'admins_affected' => $result['admins_affected'],
            'deleted' => $result['deleted'],
        ]);

        return response()->json([
            'level' => $result['level'],
            'mode' => $result['mode'],
            'initialized' => false,
            'admins_affected' => $result['admins_affected'],
            'deleted' => $result['deleted'],
        ]);
    }

    private function operator(Request $request): string
    {
        return (string) $request->attributes->get('nexora_operator', '');
    }

    private function validateJson(Request $request, array $rules, string $operator, string $action): array
    {
        try {
            return $request->validate($rules);
        } catch (ValidationException $e) {
            $this->manage->audit($operator, $action, 'rejected', details: ['errors' => $e->errors()]);
            throw $e;
        }
    }

    private function rejected(string $operator, string $action, ValidationException $e, ?string $targetType = null, string|int|null $targetId = null): JsonResponse
    {
        $this->manage->audit($operator, $action, 'rejected', $targetType, $targetId, ['errors' => $e->errors()]);

        return response()->json([
            'error' => collect($e->errors())->flatten()->first() ?? 'Request rejected.',
            'code' => 'rejected',
            'errors' => $e->errors(),
        ], 422);
    }

    private function error(int $status, string $code, string $message): JsonResponse
    {
        return response()->json(['error' => $message, 'code' => $code], $status);
    }
}
