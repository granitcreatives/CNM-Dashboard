<?php
$file = 'C:/Users/Preoator/Local Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/app/Services/DatabaseServiceProvider.php';
$content = file_get_contents($file);

$target = "        // Lecture Progress Repository\r\n        \$this->container->singleton(\\CNM\\Dashboard\\Database\\LectureProgressRepository::class, function(\$container) {\r\n            return new \\CNM\\Dashboard\\Database\\LectureProgressRepository(\r\n                \$container->make(\\CNM\\Dashboard\\Database\\CourseRepository::class),\r\n                \$container->make(\\CNM\\Dashboard\\Services\\OutboxWorkerService::class)\r\n            );\r\n        });";

$bindings = "        // Lecture Progress Repository\r\n        \$this->container->singleton(\\CNM\\Dashboard\\Database\\LectureProgressRepository::class, function(\$container) {\r\n            return new \\CNM\\Dashboard\\Database\\LectureProgressRepository(\r\n                \$container->make(\\CNM\\Dashboard\\Database\\CourseRepository::class),\r\n                \$container->make(\\CNM\\Dashboard\\Services\\OutboxWorkerService::class)\r\n            );\r\n        });\r\n\r\n        // Course Admin Controller\r\n        \$this->container->singleton(\\CNM\\Dashboard\\App\\Controllers\\CourseAdminController::class, function(\$container) {\r\n            return new \\CNM\\Dashboard\\App\\Controllers\\CourseAdminController(\r\n                \$container->make(\\CNM\\Dashboard\\Database\\CourseRepository::class),\r\n                \$container->make(\\CNM\\Dashboard\\Services\\Auth\\AuthorizationService::class)\r\n            );\r\n        });\r\n\r\n        // Course Student Controller\r\n        \$this->container->singleton(\\CNM\\Dashboard\\App\\Controllers\\CourseStudentController::class, function(\$container) {\r\n            return new \\CNM\\Dashboard\\App\\Controllers\\CourseStudentController(\r\n                \$container->make(\\CNM\\Dashboard\\Database\\CourseRepository::class),\r\n                \$container->make(\\CNM\\Dashboard\\Database\\LectureProgressRepository::class),\r\n                \$container->make(\\CNM\\Dashboard\\Contracts\\MediaProviderInterface::class),\r\n                \$container->make(\\CNM\\Dashboard\\Services\\Auth\\AuthorizationService::class),\r\n                \$container->make(\\CNM\\Dashboard\\Database\\EntitlementRepository::class),\r\n                \$container->make(\\CNM\\Dashboard\\App\\View::class)\r\n            );\r\n        });";

if (strpos($content, $target) !== false) {
    $content = str_replace($target, $bindings, $content);
    file_put_contents($file, $content);
    echo "Successfully bound CourseAdminController and CourseStudentController\n";
} else {
    echo "Target not found!\n";
}
