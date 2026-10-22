<?php
namespace CNM\Dashboard\Services;

/**
 * ChapterWeightageData
 * SINGLE AUTHORITATIVE SOURCE OF TRUTH for chapter weightage data across CNM Student OS.
 * Supported Datasets:
 * - JEE Main: Class 11 & Class 12 Physics, Chemistry, Mathematics (% Weightage)
 * - NEET: Class 11 & Class 12 Biology (Question counts normalized to %)
 */
class ChapterWeightageData {

    /**
     * Total questions reference for NEET Biology normalization
     */
    const NEET_BIO_CLASS11_TOTAL_QUESTIONS = 58;
    const NEET_BIO_CLASS12_TOTAL_QUESTIONS = 56;
    const NEET_BIO_COMBINED_TOTAL_QUESTIONS = 114;

    /**
     * Weightage Model Metadata
     * Clearly labels configured weightages as planning assumptions based on past trends,
     * not verified / guaranteed official exam facts.
     */
    const DATASET_VERSION = 'v2025.1';
    const DATASET_CITATION = 'Curated syllabus model v2025.1 (Planning assumption based on past question distribution trends, not official NTA fact)';
    const IS_VERIFIED_EXAM_FACT = false;

    /**
     * Master Authoritative Weightage Dataset
     */
    private static array $dataset = [
        'JEE' => [
            'Class 11' => [
                'Physics' => [
                    'Units and Measurements, Basic Mathematics and Vectors' => 5.0,
                    'Motion in a Straight Line' => 2.5,
                    'Motion in a Plane and Relative Motion' => 3.0,
                    'Laws of Motion and Friction' => 4.0,
                    'Work, Energy and Power' => 4.5,
                    'Circular Motion' => 2.5,
                    'Centre of Mass, Collisions and Momentum' => 4.0,
                    'Rotational Motion' => 6.0,
                    'Gravitation' => 4.0,
                    'Mechanical Properties of Solids' => 2.0,
                    'Fluid Mechanics' => 3.5,
                    'Simple Harmonic Motion' => 3.5,
                    'Waves' => 4.0,
                    'Thermal Physics' => 3.0,
                    'Kinetic Theory of Gases and Thermodynamics' => 7.0
                ],
                'Chemistry' => [
                    'Some Basic Concepts of Chemistry' => 3.5,
                    'Structure of Atom' => 4.5,
                    'Classification of Elements and Periodicity in Properties' => 3.5,
                    'Chemical Bonding and Molecular Structure' => 7.0,
                    'Chemical Equillibrium' => 3.5,
                    'Ionic Equillibrium' => 4.0,
                    'Redox Reactions' => 2.5,
                    'Organic Chemistry -Some Basic Principles and Techniques' => 7.0,
                    'Hydrocarbons' => 5.5
                ],
                'Mathematics' => [
                    'Sets, Relations and Functions' => 4.0,
                    'Trigonometric Functions' => 3.5,
                    'Complex Numbers and Quadratic Equations' => 6.0,
                    'Linear Inequalities' => 1.5,
                    'Permutations and Combinations' => 4.5,
                    'Binomial Theorem' => 4.5,
                    'Sequences and Series' => 5.0,
                    'Straight Lines' => 4.0,
                    'Conic Sections' => 7.0,
                    'Introduction to Three Dimensional Geometry' => 2.5,
                    'Limit and Derivatives' => 4.5,
                    'Statistics' => 3.0,
                    'Probability' => 4.0,
                    'Principle of Mathematical Induction' => 1.0,
                    'Mathematical Reasoning' => 2.0,
                    'Properties of Triangles' => 1.5
                ]
            ],
            'Class 12' => [
                'Physics' => [
                    'Electrostatics' => 6.5,
                    'Capacitance' => 3.5,
                    'Current Electricity' => 8.0,
                    'Magnetic Effect of Current' => 6.0,
                    'Magnetism and Matter' => 2.5,
                    'Electromagnetic Induction' => 4.0,
                    'Alternating Current and Electromagnetic Waves' => 5.0,
                    'Ray Optics and Optical Instruments' => 7.0,
                    'Wave Optics' => 4.0,
                    'Modern Physics' => 10.0,
                    'Semiconductor and Communication Systems' => 6.0
                ],
                'Chemistry' => [
                    'Solutions' => 4.5,
                    'Electrochemistry' => 5.5,
                    'Chemical Kinetics' => 4.5,
                    'The s-Block Elements' => 2.5,
                    'The p-Block Elements' => 6.0,
                    'The d and f-Block Elements' => 4.5,
                    'Coordination Compounds' => 6.5,
                    'Haloalkanes and Haloarenes' => 4.0,
                    'Alcohols, Phenols and Ethers' => 4.5,
                    'Aldehydes, Ketones and Carboxylic Acids' => 6.5,
                    'Amines' => 4.0,
                    'Biomolecules' => 3.5,
                    'Surface Chemistry' => 2.5,
                    'Polymers' => 2.0,
                    'Chemistry in Everyday Life' => 2.0
                ],
                'Mathematics' => [
                    'Relations and Functions' => 3.0,
                    'Inverse Trigonometric Functions' => 2.5,
                    'Determinants and Matrices' => 8.0,
                    'Continuity and Differentiability' => 4.5,
                    'Application of Derivatives' => 6.0,
                    'Integrals' => 8.5,
                    'Application of Integrals' => 3.5,
                    'Differential Equations' => 4.5,
                    'Vector Algebra' => 5.5,
                    'Three Dimensional Geometry' => 8.0,
                    'Linear Programming' => 1.5,
                    'Probability' => 5.5
                ]
            ]
        ],
        'NEET' => [
            'Class 11' => [
                'Biology' => [
                    'The Living World' => ['questions' => 1],
                    'Biological Classification' => ['questions' => 3],
                    'Plant Kingdom' => ['questions' => 3],
                    'Animal Kingdom' => ['questions' => 4],
                    'Morphology of Flowering Plants' => ['questions' => 4],
                    'Anatomy of Flowering Plants' => ['questions' => 3],
                    'Structural Organisation in Animals' => ['questions' => 3],
                    'Cell: The Unit of Life' => ['questions' => 4],
                    'Biomolecules' => ['questions' => 3],
                    'Cell Cycle and Cell Division' => ['questions' => 4],
                    'Transport in Plants' => ['questions' => 2],
                    'Mineral Nutrition' => ['questions' => 2],
                    'Photosynthesis in Higher Plants' => ['questions' => 3],
                    'Respiration in Plants' => ['questions' => 2],
                    'Plant Growth and Development' => ['questions' => 3],
                    'Digestion and Absorption' => ['questions' => 2],
                    'Breathing and Exchange of Gases' => ['questions' => 2],
                    'Body Fluids and Circulation' => ['questions' => 3],
                    'Excretory Products and Their Elimination' => ['questions' => 2],
                    'Locomotion and Movement' => ['questions' => 2],
                    'Neural Control and Coordination' => ['questions' => 2],
                    'Chemical Coordination and Integration' => ['questions' => 3]
                ]
            ],
            'Class 12' => [
                'Biology' => [
                    'Reproduction in Organisms' => ['questions' => 1],
                    'Sexual Reproduction in Flowering Plants' => ['questions' => 4],
                    'Human Reproduction' => ['questions' => 3],
                    'Reproductive Health' => ['questions' => 3],
                    'Principles of Inheritance and Variation' => ['questions' => 6],
                    'Molecular Basis of Inheritance' => ['questions' => 7],
                    'Evolution' => ['questions' => 3],
                    'Human Health and Disease' => ['questions' => 3],
                    'Strategies for Enhancement in Food Production' => ['questions' => 2],
                    'Microbes in Human Welfare' => ['questions' => 2],
                    'Biotechnology: Principles and Processes' => ['questions' => 5],
                    'Biotechnology and Its Applications' => ['questions' => 4],
                    'Organisms and Populations' => ['questions' => 3],
                    'Ecosystem' => ['questions' => 3],
                    'Biodiversity and Conservation' => ['questions' => 3],
                    'Environmental Issues' => ['questions' => 3]
                ]
            ]
        ]
    ];

    /**
     * Normalize chapter string for robust matching.
     */
    public static function normalizeChapterName(string $name): string {
        // Strip leading digits and punctuation (e.g., "01 ", "01. ", "1 - ")
        $cleaned = preg_replace('/^\s*\d+[\s\.\-\:]*/', '', $name);
        // Replace non-alphanumeric chars with single space, lowercase
        $cleaned = strtolower(trim(preg_replace('/[^a-zA-Z0-9]+/', ' ', $cleaned)));
        return $cleaned;
    }

    /**
     * Lookup authoritative weightage for a given Exam, Class, Subject, and Chapter Name.
     */
    public static function getWeightage(string $exam, string $classKey, string $subject, string $chapterName): array {
        $examNorm = strtoupper(trim($exam));
        $classNorm = (strpos($classKey, '11') !== false) ? 'Class 11' : ((strpos($classKey, '12') !== false) ? 'Class 12' : $classKey);
        $subjNorm = ucfirst(strtolower(trim($subject)));

        // Default Response when weightage is unavailable
        $fallback = [
            'weightage_available'    => false,
            'normalized_weightage'   => null,
            'raw_question_count'     => null,
            'weightage_label'        => 'Weightage unavailable',
            'source_metric'          => 'none',
            'matched_chapter'        => null,
            'dataset_version'        => self::DATASET_VERSION,
            'source_citation'        => self::DATASET_CITATION,
            'is_verified'            => false,
            'is_planning_assumption' => true,
        ];

        if (!isset(self::$dataset[$examNorm][$classNorm][$subjNorm])) {
            return $fallback;
        }

        $subjectMap = self::$dataset[$examNorm][$classNorm][$subjNorm];
        $targetNormalized = self::normalizeChapterName($chapterName);

        $matchedKey = null;
        $matchedValue = null;

        // 1. Try exact match
        if (isset($subjectMap[$chapterName])) {
            $matchedKey = $chapterName;
            $matchedValue = $subjectMap[$chapterName];
        } else {
            // 2. Try normalized string match
            foreach ($subjectMap as $key => $val) {
                if (self::normalizeChapterName($key) === $targetNormalized) {
                    $matchedKey = $key;
                    $matchedValue = $val;
                    break;
                }
            }
        }

        if ($matchedValue === null) {
            return $fallback;
        }

        // Handle Percentage Weightage (JEE Main)
        if (is_numeric($matchedValue)) {
            $pct = (float) $matchedValue;
            return [
                'weightage_available'    => true,
                'normalized_weightage'   => $pct,
                'raw_question_count'     => null,
                'weightage_label'        => sprintf('%.2f%%', $pct),
                'source_metric'          => 'percentage',
                'matched_chapter'        => $matchedKey,
                'dataset_version'        => self::DATASET_VERSION,
                'source_citation'        => self::DATASET_CITATION,
                'is_verified'            => self::IS_VERIFIED_EXAM_FACT,
                'is_planning_assumption' => true,
            ];
        }

        // Handle Question Count (NEET Biology)
        if (is_array($matchedValue) && isset($matchedValue['questions'])) {
            $qCount = (int) $matchedValue['questions'];
            $totalQs = ($classNorm === 'Class 11') 
                ? self::NEET_BIO_CLASS11_TOTAL_QUESTIONS 
                : self::NEET_BIO_CLASS12_TOTAL_QUESTIONS;

            $normalizedPct = round(($qCount / $totalQs) * 100, 2);

            return [
                'weightage_available'    => true,
                'normalized_weightage'   => $normalizedPct,
                'raw_question_count'     => $qCount,
                'weightage_label'        => sprintf('%d Qs (%.1f%%)', $qCount, $normalizedPct),
                'source_metric'          => 'question_count',
                'matched_chapter'        => $matchedKey,
                'dataset_version'        => self::DATASET_VERSION,
                'source_citation'        => self::DATASET_CITATION,
                'is_verified'            => self::IS_VERIFIED_EXAM_FACT,
                'is_planning_assumption' => true,
            ];
        }

        return $fallback;
    }

    /**
     * Get all available chapters for an Exam, Class, and Subject with weightages.
     */
    public static function getSubjectDataset(string $exam, string $classKey, string $subject): array {
        $examNorm = strtoupper(trim($exam));
        $classNorm = (strpos($classKey, '11') !== false) ? 'Class 11' : ((strpos($classKey, '12') !== false) ? 'Class 12' : $classKey);
        $subjNorm = ucfirst(strtolower(trim($subject)));

        return self::$dataset[$examNorm][$classNorm][$subjNorm] ?? [];
    }
}
