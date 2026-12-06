<?php

declare(strict_types=1);

namespace Payroll\Controllers;

use InvalidArgumentException;
use PDOException;
use Payroll\Http\AccessControl;
use Payroll\Http\ApiResponse;
use Payroll\Repositories\AuditRepository;
use Payroll\Repositories\UserRepository;
use Throwable;

/**
 * Allows a signed-in user to update their own contact and personal details.
 */
final class ProfileController
{
    private const USER_ROLES = ['admin', 'hr', 'manager', 'employee', 'accountant'];

    public function __construct(
        private UserRepository $users,
        private AccessControl $access,
        private AuditRepository $audit
    ) {
    }

    public function show(): string
    {
        $user = $this->access->userFor(self::USER_ROLES);
        if ($user === null) {
            return $this->access->errorFor(self::USER_ROLES, 'Sign in to view your account.');
        }
        $profile = $this->users->profile((int) $user['id']);
        return $profile === null
            ? ApiResponse::json('not-found', 'Account profile not found.')
            : ApiResponse::json('success', 'Account profile retrieved.', ['profile' => $profile]);
    }

    public function update(array $input): string
    {
        $actor = $this->access->userFor(['admin']);
        if ($actor === null) {
            return $this->access->errorFor(['admin'], 'Administrator access required to update account details.');
        }
        $profile = $this->users->profile((int) $actor['id']);
        if ($profile === null) {
            return ApiResponse::json('not-found', 'Account profile not found.');
        }

        $email = trim((string) ($input['email'] ?? ''));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return ApiResponse::json('error', 'Enter a valid email address.', [], ['email']);
        }
        $employee = null;
        try {
            if ($profile['employee_id'] !== null) {
                $employee = $this->validateEmployeeDetails($input);
            }
            if (!$this->users->updateProfile((int) $actor['id'], [
                'email' => $email,
                'employee' => $employee,
            ])) {
                return ApiResponse::json('not-found', 'Account profile not found.');
            }
        } catch (InvalidArgumentException $exception) {
            return ApiResponse::json('error', $exception->getMessage());
        } catch (PDOException $exception) {
            if (str_contains(strtolower($exception->getMessage()), 'unique')) {
                return ApiResponse::json('error', 'That email address is already in use.', [], ['email']);
            }
            error_log('Account profile update failed: ' . $exception->getMessage());
            return ApiResponse::json('internal-error', 'Your account details could not be saved.');
        } catch (Throwable $exception) {
            error_log('Account profile update failed: ' . $exception->getMessage());
            return ApiResponse::json('internal-error', 'Your account details could not be saved.');
        }

        $this->audit->record($actor['id'], 'update-profile', 'user', $actor['id'], [
            'changed_fields' => $employee === null
                ? ['email']
                : ['email', 'first_name', 'middle_name', 'last_name', 'phone', 'sex', 'birthday', 'civil_status'],
        ]);
        return ApiResponse::json('success', 'Account details updated.', [
            'profile' => $this->users->profile((int) $actor['id']),
        ]);
    }

    private function validateEmployeeDetails(array $input): array
    {
        $firstName = trim((string) ($input['first_name'] ?? ''));
        $middleName = trim((string) ($input['middle_name'] ?? ''));
        $lastName = trim((string) ($input['last_name'] ?? ''));
        $phone = trim((string) ($input['phone'] ?? ''));
        $sex = (string) ($input['sex'] ?? 'unspecified');
        $birthday = trim((string) ($input['birthday'] ?? ''));
        $civilStatus = (string) ($input['civil_status'] ?? 'single');
        if (
            $firstName === '' || $lastName === ''
            || strlen($firstName) > 100 || strlen($middleName) > 100 || strlen($lastName) > 100
            || strlen($phone) > 40
            || !in_array($sex, ['female', 'male', 'other', 'unspecified'], true)
            || !in_array($civilStatus, ['single', 'married', 'widowed', 'divorced', 'seperated'], true)
            || ($birthday !== '' && !$this->validDate($birthday))
        ) {
            throw new InvalidArgumentException('Check your name, phone, birthday, and personal details.');
        }
        return [
            'first_name' => $firstName,
            'middle_name' => $middleName === '' ? null : $middleName,
            'last_name' => $lastName,
            'phone' => $phone === '' ? null : $phone,
            'sex' => $sex,
            'birthday' => $birthday === '' ? null : $birthday,
            'civil_status' => $civilStatus,
        ];
    }

    private function validDate(string $date): bool
    {
        $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        return $parsed !== false && $parsed->format('Y-m-d') === $date;
    }
}
