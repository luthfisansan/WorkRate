<?php

use App\Domain\Assessment\Providers\AssessmentServiceProvider;
use App\Domain\Attendance\Providers\AttendanceServiceProvider;
use App\Domain\Dss\Providers\DssServiceProvider;
use App\Domain\Employee\Providers\EmployeeServiceProvider;
use App\Domain\Identity\Providers\IdentityServiceProvider;
use App\Domain\Organization\Providers\OrganizationServiceProvider;
use App\Domain\Reporting\Providers\ReportingServiceProvider;
use App\Domain\Work\Providers\WorkServiceProvider;
use App\Providers\AppServiceProvider;

return [
    AppServiceProvider::class,
    IdentityServiceProvider::class,
    OrganizationServiceProvider::class,
    EmployeeServiceProvider::class,
    WorkServiceProvider::class,
    AttendanceServiceProvider::class,
    AssessmentServiceProvider::class,
    DssServiceProvider::class,
    ReportingServiceProvider::class,
];
