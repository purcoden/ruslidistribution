<?php

namespace App\Support\Enums;

enum ActivityEvent: string
{
    case Login = 'auth.login';
    case LoginFailed = 'auth.login_failed';
    case Lockout = 'auth.lockout';
    case Logout = 'auth.logout';
    case PasswordChanged = 'account.password_changed';
    case PasswordResetRequested = 'account.password_reset_requested';
    case PasswordReset = 'account.password_reset';
    case PasswordResetFailed = 'account.password_reset_failed';
    case CompanySwitched = 'company.switched';
    case CompanyUpdated = 'company.updated';
    case UserCreated = 'user.created';
    case UserUpdated = 'user.updated';
    case UserPasswordReset = 'user.password_reset';
    case RoleCreated = 'role.created';
    case RoleUpdated = 'role.updated';
    case RoleDeleted = 'role.deleted';
    case AccessDenied = 'access.denied';
    case Rejected = 'request.rejected';
    case Other = 'request.other';

    public function label(): string
    {
        return match ($this) {
            self::Login => 'Signed in',
            self::LoginFailed => 'Failed sign-in',
            self::Lockout => 'Sign-in locked',
            self::Logout => 'Signed out',
            self::PasswordChanged => 'Password changed',
            self::PasswordResetRequested => 'Reset link requested',
            self::PasswordReset => 'Password reset by email',
            self::PasswordResetFailed => 'Reset link rejected',
            self::CompanySwitched => 'Switched company',
            self::CompanyUpdated => 'Company updated',
            self::UserCreated => 'User added',
            self::UserUpdated => 'User updated',
            self::UserPasswordReset => 'Password reset by admin',
            self::RoleCreated => 'Role created',
            self::RoleUpdated => 'Role updated',
            self::RoleDeleted => 'Role deleted',
            self::AccessDenied => 'Access denied',
            self::Rejected => 'Action rejected',
            self::Other => 'Other action',
        };
    }

    /**
     * Badge colour group: success, danger, warning or neutral.
     */
    public function tone(): string
    {
        return match ($this) {
            self::LoginFailed, self::Lockout, self::AccessDenied, self::PasswordResetFailed, self::RoleDeleted => 'danger',
            self::PasswordChanged, self::PasswordReset, self::UserPasswordReset, self::PasswordResetRequested, self::Rejected => 'warning',
            self::Login, self::UserCreated, self::RoleCreated => 'success',
            default => 'neutral',
        };
    }

    /**
     * @return array<string, string> value => label, for filters
     */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $e) => [$e->value => $e->label()])->all();
    }
}
