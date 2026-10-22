<?php
$file = 'C:/Users/Preoator/Local Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/app/Services/DatabaseServiceProvider.php';
$content = file_get_contents($file);

$target = "        // Outbox Worker Service singleton\r\n        \$this->container->singleton(\\CNM\\Dashboard\\Services\\OutboxWorkerService::class, function() {\r\n            return new \\CNM\\Dashboard\\Services\\OutboxWorkerService();\r\n        });";

$bindings = "        // Outbox Worker Service singleton\r\n        \$this->container->singleton(\\CNM\\Dashboard\\Services\\OutboxWorkerService::class, function() {\r\n            return new \\CNM\\Dashboard\\Services\\OutboxWorkerService();\r\n        });\r\n\r\n        // Media Provider Interface\r\n        \$this->container->singleton(\\CNM\\Dashboard\\Contracts\\MediaProviderInterface::class, function() {\r\n            return new \\CNM\\Dashboard\\Services\\Media\\LocalFixtureMediaProvider();\r\n        });\r\n\r\n        // Course Repository\r\n        \$this->container->singleton(\\CNM\\Dashboard\\Database\\CourseRepository::class, function(\$container) {\r\n            return new \\CNM\\Dashboard\\Database\\CourseRepository(\r\n                \$container->make(\\CNM\\Dashboard\\Database\\EntitlementRepository::class)\r\n            );\r\n        });\r\n\r\n        // Lecture Progress Repository\r\n        \$this->container->singleton(\\CNM\\Dashboard\\Database\\LectureProgressRepository::class, function(\$container) {\r\n            return new \\CNM\\Dashboard\\Database\\LectureProgressRepository(\r\n                \$container->make(\\CNM\\Dashboard\\Database\\CourseRepository::class),\r\n                \$container->make(\\CNM\\Dashboard\\Services\\OutboxWorkerService::class)\r\n            );\r\n        });";

if (strpos($content, $target) !== false) {
    $newContent = str_replace($target, $bindings, $content);
    file_put_contents($file, $newContent);
    echo "Successfully bound CourseRepository, LectureProgressRepository, MediaProviderInterface\n";
} else {
    echo "Target not found!\n";
}
