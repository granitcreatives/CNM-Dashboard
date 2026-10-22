<?php
$file = 'C:/Users/Preoator/Local Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/routes/web.php';
$content = file_get_contents($file);

$append = "\r\n\r\n// 9. LMS Course Admin API Endpoints\r\n" .
"\$router->get('/courses/admin/all', \\CNM\\Dashboard\\App\\Controllers\\CourseAdminController::class . '@listAll');\r\n" .
"\$router->get('/courses/admin/{id}', \\CNM\\Dashboard\\App\\Controllers\\CourseAdminController::class . '@getCourseTree');\r\n" .
"\$router->post('/courses', \\CNM\\Dashboard\\App\\Controllers\\CourseAdminController::class . '@createCourse');\r\n" .
"\$router->post('/courses/{id}', \\CNM\\Dashboard\\App\\Controllers\\CourseAdminController::class . '@updateCourse');\r\n" .
"\$router->put('/courses/{id}', \\CNM\\Dashboard\\App\\Controllers\\CourseAdminController::class . '@updateCourse');\r\n" .
"\$router->delete('/courses/{id}', \\CNM\\Dashboard\\App\\Controllers\\CourseAdminController::class . '@deleteCourse');\r\n" .
"\$router->post('/courses/{id}/sections', \\CNM\\Dashboard\\App\\Controllers\\CourseAdminController::class . '@createSection');\r\n" .
"\$router->post('/courses/sections/{id}', \\CNM\\Dashboard\\App\\Controllers\\CourseAdminController::class . '@updateSection');\r\n" .
"\$router->put('/courses/sections/{id}', \\CNM\\Dashboard\\App\\Controllers\\CourseAdminController::class . '@updateSection');\r\n" .
"\$router->delete('/courses/sections/{id}', \\CNM\\Dashboard\\App\\Controllers\\CourseAdminController::class . '@deleteSection');\r\n" .
"\$router->post('/courses/{id}/lessons', \\CNM\\Dashboard\\App\\Controllers\\CourseAdminController::class . '@createLesson');\r\n" .
"\$router->post('/courses/lessons/{id}', \\CNM\\Dashboard\\App\\Controllers\\CourseAdminController::class . '@updateLesson');\r\n" .
"\$router->put('/courses/lessons/{id}', \\CNM\\Dashboard\\App\\Controllers\\CourseAdminController::class . '@updateLesson');\r\n" .
"\$router->delete('/courses/lessons/{id}', \\CNM\\Dashboard\\App\\Controllers\\CourseAdminController::class . '@deleteLesson');\r\n\r\n" .
"// 10. LMS Student Learning API Endpoints\r\n" .
"\$router->get('/courses/catalogue', \\CNM\\Dashboard\\App\\Controllers\\CourseStudentController::class . '@catalogue');\r\n" .
"\$router->get('/courses/{id}', \\CNM\\Dashboard\\App\\Controllers\\CourseStudentController::class . '@courseDetail');\r\n" .
"\$router->get('/courses/lessons/{id}', \\CNM\\Dashboard\\App\\Controllers\\CourseStudentController::class . '@lessonView');\r\n" .
"\$router->post('/courses/lessons/{id}/session', \\CNM\\Dashboard\\App\\Controllers\\CourseStudentController::class . '@requestPlaybackSession');\r\n" .
"\$router->get('/courses/lessons/{id}/media', \\CNM\\Dashboard\\App\\Controllers\\CourseStudentController::class . '@mediaStream');\r\n" .
"\$router->post('/courses/lessons/{id}/progress', \\CNM\\Dashboard\\App\\Controllers\\CourseStudentController::class . '@saveProgress');\r\n" .
"\$router->post('/courses/lessons/{id}/complete', \\CNM\\Dashboard\\App\\Controllers\\CourseStudentController::class . '@completeLesson');\r\n\r\n" .
"// 11. LMS Student Web Page Routes\r\n" .
"\$router->web('/dashboard/courses', 'CNM\\\\Dashboard\\\\App\\\\Controllers\\\\CourseStudentController@showCatalogueWeb', [\r\n" .
"    LoginMiddleware::class,\r\n" .
"    StudentRoleMiddleware::class\r\n" .
"]);\r\n" .
"\$router->web('/dashboard/courses/lesson/{id}', 'CNM\\\\Dashboard\\\\App\\\\Controllers\\\\CourseStudentController@showLessonWeb', [\r\n" .
"    LoginMiddleware::class,\r\n" .
"    StudentRoleMiddleware::class\r\n" .
"]);\r\n";

if (strpos($content, "\r\n") === false) {
    $append = str_replace("\r\n", "\n", $append);
}

$content .= $append;
file_put_contents($file, $content);
echo "Successfully updated routes/web.php\n";
