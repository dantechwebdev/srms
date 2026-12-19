<?php

namespace App\Enums;

enum UserRole: string
{
    case Admin   = 'admin';
    case Teacher = 'teacher';
    case Student = 'student';
    case Parent  = 'parent';

    public function label(): string
    {
        return match($this) {
            UserRole::Admin   => 'Administrator',
            UserRole::Teacher => 'Teacher',
            UserRole::Student => 'Student',
            UserRole::Parent  => 'Guardian (portal disabled)',
        };
    }

    public function dashboardRoute(): string
    {
        return match($this) {
            UserRole::Admin   => 'admin.dashboard',
            UserRole::Teacher => 'teacher.dashboard',
            UserRole::Student => 'student.dashboard',
            UserRole::Parent  => 'auth.login',
        };
    }
}
