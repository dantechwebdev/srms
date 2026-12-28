<?php

namespace App\Enums;

/**
 * `admin` is the retired central Super Admin role. It is retained only
 * so legacy rows remain readable; those accounts are deactivated by
 * migration and have no operational access. The administrator of a
 * school-level module is `level_admin`, scoped to exactly one level.
 */
enum UserRole: string
{
    case Admin   = 'admin';
    case LevelAdmin = 'level_admin';
    case Teacher = 'teacher';
    case Student = 'student';
    case Parent  = 'parent';

    public function label(): string
    {
        return match($this) {
            UserRole::Admin   => 'Legacy administrator (disabled)',
            UserRole::LevelAdmin => 'Module Administrator',
            UserRole::Teacher => 'Teacher',
            // The role itself carries no level; module UI labels it
            // pupil/student from the account's module instead.
            UserRole::Student => 'Learner',
            UserRole::Parent  => 'Guardian (portal disabled)',
        };
    }

    public function dashboardRoute(): string
    {
        return match($this) {
            UserRole::Admin   => 'auth.login',
            UserRole::LevelAdmin => 'level-admin.dashboard',
            UserRole::Teacher => 'teacher.dashboard',
            UserRole::Student => 'student.dashboard',
            UserRole::Parent  => 'auth.login',
        };
    }
}
