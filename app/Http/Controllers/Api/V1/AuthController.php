<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\Concerns\AuthorizesApiStudent;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ApiLoginRequest;
use App\Http\Resources\V1\UserResource;
use App\Services\Auth\ApiTokenService;
use App\Services\Auth\LoginService;
use App\Support\ApiFormat;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

final class AuthController extends Controller
{
    use AuthorizesApiStudent;

    public function login(ApiLoginRequest $request, LoginService $logins, ApiTokenService $tokens): JsonResponse
    {
        $validated = $request->validated();
        $ip = (string) ($request->ip() ?? '0.0.0.0');

        $user = $logins->attempt(
            (string) $validated['login'],
            (string) $validated['password'],
            $ip,
        );

        $abilities = $tokens->abilitiesFor($user);

        if ($abilities === []) {
            return ApiResponse::error('API access is not available for this role.', 403);
        }

        if ($user->requiresTwoFactor() && ! $user->hasTwoFactorEnabled()) {
            return ApiResponse::error('Two-factor authentication must be set up in the web portal before using the API.', 403);
        }

        if ($user->hasTwoFactorEnabled()) {
            $otp = trim((string) ($validated['otp'] ?? ''));

            if ($otp === '') {
                throw ValidationException::withMessages([
                    'otp' => ['The two-factor authentication code is required.'],
                ]);
            }

            try {
                $logins->verifyTwoFactor($user, $otp, $ip);
            } catch (ValidationException $e) {
                throw ValidationException::withMessages([
                    'otp' => $e->errors()['code'] ?? ['The authentication code is invalid.'],
                ]);
            }
        }

        $issued = $tokens->issueToken($user, (string) $validated['device_name'], $abilities, $ip);
        $user->load('roles:id,name');

        return ApiResponse::success([
            'token' => $issued['token'],
            'token_type' => 'Bearer',
            'expires_at' => ApiFormat::dateTime($issued['expires_at']),
            'abilities' => $issued['abilities'],
            'user' => UserResource::make($user)->resolve($request),
        ]);
    }

    public function logout(Request $request, ApiTokenService $tokens): JsonResponse
    {
        $tokens->revokeCurrentToken($this->apiUser($request));

        return ApiResponse::success(null, 'Logged out.');
    }

    public function me(Request $request): JsonResponse
    {
        $user = $this->apiUser($request)->load([
            'roles:id,name',
            'student.user:id,name',
            'student.course:id,code,name',
            'student.currentSemester:id,number,name',
            'student.division:id,name',
            'guardian.students.user:id,name',
            'guardian.students.course:id,code,name',
            'guardian.students.currentSemester:id,number,name',
            'guardian.students.division:id,name',
            'faculty.department:id,code,name',
        ]);

        return ApiResponse::success(UserResource::make($user)->resolve($request));
    }
}
