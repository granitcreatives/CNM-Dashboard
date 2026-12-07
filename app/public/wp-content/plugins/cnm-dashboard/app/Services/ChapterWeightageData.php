<?php
namespace CNM\Dashboard\Services;

/**
 * ChapterWeightageData
 * SINGLE AUTHORITATIVE SOURCE OF TRUTH for 2025/2026 NTA/NMC chapter weightage data across CNM Student OS.
 *
 * Supported Distinct Datasets (each normalized to EXACTLY 100.0% per subject across Class 11 + Class 12):
 *  - JEE_MAIN     : Class 11 & Class 12 Physics, Chemistry, Mathematics (NTA 2025/2026 reduced syllabus)
 *  - JEE_ADVANCED : Class 11 & Class 12 Physics, Chemistry, Mathematics (IIT JEE Advanced distinct weights)
 *  - NEET         : Class 11 & Class 12 Physics, Chemistry (distinct NEET weights), Biology (90 Qs exact)
 *
 * Permanently purged 15 NTA/NMC deleted chapters + Communication Systems (renamed to Semiconductor Electronics).
 */
class ChapterWeightageData {

    /**
     * Official NTA/NMC NEET Biology question counts (44 Class 11 + 46 Class 12 = 90 Qs total).
     */
    const NEET_BIO_CLASS11_TOTAL_QUESTIONS = 44;
    const NEET_BIO_CLASS12_TOTAL_QUESTIONS = 46;
    const NEET_BIO_COMBINED_TOTAL_QUESTIONS = 90;

    /**
     * Weightage Model Metadata.
     * Clearly labels configured weightages as planning assumptions based on past trends,
     * not guaranteed official future exam facts.
     */
    const DATASET_VERSION = 'v2026.1';
    const DATASET_CITATION = 'Curated 2025/2026 NTA/NMC syllabus model v2026.1 (Planning model assumption based on past question distribution trends, not official NTA fact)';
    const IS_VERIFIED_EXAM_FACT = false;

    /**
     * Authoritative list of permanently deleted NTA/NMC syllabus chapters (for audit guards).
     */
    public const DELETED_CHAPTERS = [
        'The s-Block Elements',
        's-Block Elements',
        'Surface Chemistry',
        'Polymers',
        'Chemistry in Everyday Life',
        'Principle of Mathematical Induction',
        'Mathematical Reasoning',
        'Linear Inequalities',
        'Linear Programming',
        'Properties of Triangles',
        'Communication Systems',
        'Transport in Plants',
        'Mineral Nutrition',
        'Digestion and Absorption',
        'Reproduction in Organisms',
        'Strategies for Enhancement in Food Production',
        'Environmental Issues',
    ];

    /**
     * Master Authoritative Weightage Dataset (exact 100.0% sum per subject per exam stream).
     */
    private static array $dataset = [
        'JEE_MAIN' => [
            'Class 11' => [
                'Physics' => [
                    'Units and Measurements, Basic Mathematics and Vectors' => 4.0,
                    'Motion in a Straight Line'                             => 2.0,
                    'Motion in a Plane and Relative Motion'                 => 2.5,
                    'Laws of Motion and Friction'                           => 3.5,
                    'Work, Energy and Power'                                => 3.5,
                    'Circular Motion'                                       => 2.0,
                    'Centre of Mass, Collisions and Momentum'               => 3.0,
                    'Rotational Motion'                                     => 5.0,
                    'Gravitation'                                           => 3.5,
                    'Mechanical Properties of Solids'                       => 1.5,
                    'Fluid Mechanics'                                       => 3.0,
                    'Simple Harmonic Motion'                                => 3.0,
                    'Waves'                                                 => 2.5,
                    'Thermal Physics'                                       => 2.0,
                    'Kinetic Theory of Gases and Thermodynamics'            => 5.5,
                ],
                'Chemistry' => [
                    'Some Basic Concepts of Chemistry'                             => 3.5,
                    'Structure of Atom'                                            => 4.5,
                    'Classification of Elements and Periodicity in Properties'     => 3.5,
                    'Chemical Bonding and Molecular Structure'                     => 7.0,
                    'Chemical Thermodynamics'                                      => 5.0,
                    'Chemical Equilibrium'                                         => 3.0,
                    'Ionic Equilibrium'                                            => 3.5,
                    'Redox Reactions'                                              => 2.5,
                    'Organic Chemistry: Some Basic Principles and Techniques'      => 8.0,
                    'Hydrocarbons'                                                 => 5.5,
                ],
                'Mathematics' => [
                    'Sets, Relations and Functions'                => 3.5,
                    'Trigonometric Functions'                      => 2.5,
                    'Complex Numbers and Quadratic Equations'      => 5.5,
                    'Permutations and Combinations'                => 4.0,
                    'Binomial Theorem'                             => 4.5,
                    'Sequences and Series'                         => 5.0,
                    'Straight Lines'                               => 3.5,
                    'Conic Sections'                               => 6.0,
                    'Introduction to Three Dimensional Geometry'   => 1.5,
                    'Limit and Derivatives'                        => 3.5,
                    'Statistics'                                   => 2.5,
                    'Probability'                                  => 2.0,
                ],
            ],
            'Class 12' => [
                'Physics' => [
                    'Electrostatics'                                 => 5.5,
                    'Capacitance'                                    => 3.0,
                    'Current Electricity'                            => 7.5,
                    'Magnetic Effect of Current'                     => 5.5,
                    'Magnetism and Matter'                           => 2.0,
                    'Electromagnetic Induction'                      => 3.5,
                    'Alternating Current and Electromagnetic Waves'  => 4.5,
                    'Ray Optics and Optical Instruments'             => 6.0,
                    'Wave Optics'                                    => 3.5,
                    'Modern Physics'                                 => 8.5,
                    'Semiconductor Electronics'                      => 4.0,
                ],
                'Chemistry' => [
                    'Solutions'                               => 4.5,
                    'Electrochemistry'                        => 5.5,
                    'Chemical Kinetics'                       => 4.5,
                    'The p-Block Elements'                    => 4.5,
                    'The d and f-Block Elements'              => 5.5,
                    'Coordination Compounds'                  => 8.0,
                    'Haloalkanes and Haloarenes'              => 4.0,
                    'Alcohols, Phenols and Ethers'            => 4.5,
                    'Aldehydes, Ketones and Carboxylic Acids' => 6.0,
                    'Amines'                                  => 4.0,
                    'Biomolecules'                            => 3.0,
                ],
                'Mathematics' => [
                    'Relations and Functions'         => 3.0,
                    'Inverse Trigonometric Functions' => 2.0,
                    'Determinants and Matrices'       => 8.5,
                    'Continuity and Differentiability'=> 4.5,
                    'Application of Derivatives'      => 5.5,
                    'Integrals'                       => 8.0,
                    'Application of Integrals'        => 3.5,
                    'Differential Equations'          => 4.5,
                    'Vector Algebra'                  => 6.0,
                    'Three Dimensional Geometry'      => 7.5,
                    'Probability'                     => 3.0,
                ],
            ],
        ],
        'JEE_ADVANCED' => [
            'Class 11' => [
                'Physics' => [
                    'Units and Measurements, Basic Mathematics and Vectors' => 2.5,
                    'Motion in a Straight Line'                             => 2.0,
                    'Motion in a Plane and Relative Motion'                 => 2.5,
                    'Laws of Motion and Friction'                           => 3.5,
                    'Work, Energy and Power'                                => 4.0,
                    'Circular Motion'                                       => 2.5,
                    'Centre of Mass, Collisions and Momentum'               => 4.5,
                    'Rotational Motion'                                     => 8.0,
                    'Gravitation'                                           => 3.0,
                    'Mechanical Properties of Solids'                       => 1.5,
                    'Fluid Mechanics'                                       => 4.5,
                    'Simple Harmonic Motion'                                => 3.5,
                    'Waves'                                                 => 3.0,
                    'Thermal Physics'                                       => 2.0,
                    'Kinetic Theory of Gases and Thermodynamics'            => 4.0,
                ],
                'Chemistry' => [
                    'Some Basic Concepts of Chemistry'                             => 3.0,
                    'Structure of Atom'                                            => 4.5,
                    'Classification of Elements and Periodicity in Properties'     => 2.5,
                    'Chemical Bonding and Molecular Structure'                     => 6.5,
                    'Chemical Thermodynamics'                                      => 6.5,
                    'Chemical Equilibrium'                                         => 3.0,
                    'Ionic Equilibrium'                                            => 5.5,
                    'Redox Reactions'                                              => 2.5,
                    'Organic Chemistry: Some Basic Principles and Techniques'      => 8.5,
                    'Hydrocarbons'                                                 => 5.0,
                ],
                'Mathematics' => [
                    'Sets, Relations and Functions'                => 2.5,
                    'Trigonometric Functions'                      => 3.0,
                    'Complex Numbers and Quadratic Equations'      => 6.5,
                    'Permutations and Combinations'                => 4.5,
                    'Binomial Theorem'                             => 3.5,
                    'Sequences and Series'                         => 4.5,
                    'Straight Lines'                               => 3.5,
                    'Conic Sections'                               => 7.5,
                    'Introduction to Three Dimensional Geometry'   => 1.0,
                    'Limit and Derivatives'                        => 3.0,
                    'Statistics'                                   => 0.5,
                    'Probability'                                  => 3.0,
                ],
            ],
            'Class 12' => [
                'Physics' => [
                    'Electrostatics'                                 => 7.0,
                    'Capacitance'                                    => 4.0,
                    'Current Electricity'                            => 5.5,
                    'Magnetic Effect of Current'                     => 6.0,
                    'Magnetism and Matter'                           => 1.0,
                    'Electromagnetic Induction'                      => 5.5,
                    'Alternating Current and Electromagnetic Waves'  => 2.5,
                    'Ray Optics and Optical Instruments'             => 6.5,
                    'Wave Optics'                                    => 3.5,
                    'Modern Physics'                                 => 7.0,
                    'Semiconductor Electronics'                      => 0.5,
                ],
                'Chemistry' => [
                    'Solutions'                               => 4.0,
                    'Electrochemistry'                        => 6.5,
                    'Chemical Kinetics'                       => 4.5,
                    'The p-Block Elements'                    => 5.0,
                    'The d and f-Block Elements'              => 4.0,
                    'Coordination Compounds'                  => 7.5,
                    'Haloalkanes and Haloarenes'              => 4.0,
                    'Alcohols, Phenols and Ethers'            => 5.0,
                    'Aldehydes, Ketones and Carboxylic Acids' => 6.5,
                    'Amines'                                  => 3.5,
                    'Biomolecules'                            => 2.0,
                ],
                'Mathematics' => [
                    'Relations and Functions'         => 3.5,
                    'Inverse Trigonometric Functions' => 2.0,
                    'Determinants and Matrices'       => 7.5,
                    'Continuity and Differentiability'=> 5.5,
                    'Application of Derivatives'      => 7.5,
                    'Integrals'                       => 9.5,
                    'Application of Integrals'        => 4.0,
                    'Differential Equations'          => 4.0,
                    'Vector Algebra'                  => 5.0,
                    'Three Dimensional Geometry'      => 5.0,
                    'Probability'                     => 3.5,
                ],
            ],
        ],
        'NEET' => [
            'Class 11' => [
                'Physics' => [
                    'Units and Measurements, Basic Mathematics and Vectors' => 4.5,
                    'Motion in a Straight Line'                             => 3.0,
                    'Motion in a Plane and Relative Motion'                 => 2.5,
                    'Laws of Motion and Friction'                           => 4.0,
                    'Work, Energy and Power'                                => 3.5,
                    'Circular Motion'                                       => 2.0,
                    'Centre of Mass, Collisions and Momentum'               => 2.5,
                    'Rotational Motion'                                     => 4.0,
                    'Gravitation'                                           => 4.0,
                    'Mechanical Properties of Solids'                       => 2.0,
                    'Fluid Mechanics'                                       => 2.5,
                    'Simple Harmonic Motion'                                => 2.5,
                    'Waves'                                                 => 2.0,
                    'Thermal Physics'                                       => 1.5,
                    'Kinetic Theory of Gases and Thermodynamics'            => 3.5,
                ],
                'Chemistry' => [
                    'Some Basic Concepts of Chemistry'                             => 4.0,
                    'Structure of Atom'                                            => 4.0,
                    'Classification of Elements and Periodicity in Properties'     => 4.0,
                    'Chemical Bonding and Molecular Structure'                     => 7.5,
                    'Chemical Thermodynamics'                                      => 4.0,
                    'Chemical Equilibrium'                                         => 3.0,
                    'Ionic Equilibrium'                                            => 3.0,
                    'Redox Reactions'                                              => 2.5,
                    'Organic Chemistry: Some Basic Principles and Techniques'      => 7.0,
                    'Hydrocarbons'                                                 => 5.5,
                ],
                'Biology' => [
                    'The Living World'                         => ['questions' => 1],
                    'Biological Classification'                => ['questions' => 2],
                    'Plant Kingdom'                            => ['questions' => 3],
                    'Animal Kingdom'                           => ['questions' => 3],
                    'Morphology of Flowering Plants'           => ['questions' => 3],
                    'Anatomy of Flowering Plants'              => ['questions' => 2],
                    'Structural Organisation in Animals'       => ['questions' => 2],
                    'Cell: The Unit of Life'                   => ['questions' => 3],
                    'Biomolecules'                             => ['questions' => 3],
                    'Cell Cycle and Cell Division'             => ['questions' => 4],
                    'Photosynthesis in Higher Plants'          => ['questions' => 3],
                    'Respiration in Plants'                    => ['questions' => 2],
                    'Plant Growth and Development'             => ['questions' => 2],
                    'Breathing and Exchange of Gases'          => ['questions' => 2],
                    'Body Fluids and Circulation'              => ['questions' => 2],
                    'Excretory Products and Their Elimination' => ['questions' => 2],
                    'Locomotion and Movement'                  => ['questions' => 2],
                    'Neural Control and Coordination'          => ['questions' => 1],
                    'Chemical Coordination and Integration'    => ['questions' => 2],
                ],
            ],
            'Class 12' => [
                'Physics' => [
                    'Electrostatics'                                 => 5.0,
                    'Capacitance'                                    => 2.5,
                    'Current Electricity'                            => 7.0,
                    'Magnetic Effect of Current'                     => 5.5,
                    'Magnetism and Matter'                           => 2.5,
                    'Electromagnetic Induction'                      => 3.5,
                    'Alternating Current and Electromagnetic Waves'  => 5.0,
                    'Ray Optics and Optical Instruments'             => 6.5,
                    'Wave Optics'                                    => 3.5,
                    'Modern Physics'                                 => 9.0,
                    'Semiconductor Electronics'                      => 6.0,
                ],
                'Chemistry' => [
                    'Solutions'                               => 4.5,
                    'Electrochemistry'                        => 5.0,
                    'Chemical Kinetics'                       => 4.5,
                    'The p-Block Elements'                    => 5.0,
                    'The d and f-Block Elements'              => 5.5,
                    'Coordination Compounds'                  => 7.0,
                    'Haloalkanes and Haloarenes'              => 4.5,
                    'Alcohols, Phenols and Ethers'            => 5.0,
                    'Aldehydes, Ketones and Carboxylic Acids' => 6.0,
                    'Amines'                                  => 4.5,
                    'Biomolecules'                            => 4.0,
                ],
                'Biology' => [
                    'Sexual Reproduction in Flowering Plants'  => ['questions' => 4],
                    'Human Reproduction'                       => ['questions' => 3],
                    'Reproductive Health'                      => ['questions' => 3],
                    'Principles of Inheritance and Variation'  => ['questions' => 6],
                    'Molecular Basis of Inheritance'           => ['questions' => 7],
                    'Evolution'                                => ['questions' => 3],
                    'Human Health and Disease'                 => ['questions' => 3],
                    'Microbes in Human Welfare'                => ['questions' => 2],
                    'Biotechnology: Principles and Processes'  => ['questions' => 5],
                    'Biotechnology and Its Applications'       => ['questions' => 3],
                    'Organisms and Populations'                => ['questions' => 2],
                    'Ecosystem'                                => ['questions' => 2],
                    'Biodiversity and Conservation'            => ['questions' => 3],
                ],
            ],
        ],
    ];

    /**
     * Normalized alias map bridging legacy/typo/abbreviated chapter names to canonical 2025/2026 keys.
     * Deliberately excludes all permanently deleted NTA/NMC chapters.
     *
     * @var array<string, string>
     */
    private static array $normalizedAliases = [
        // Physics Class 11
        'units measurements'                           => 'Units and Measurements, Basic Mathematics and Vectors',
        'units and measurements'                       => 'Units and Measurements, Basic Mathematics and Vectors',
        'basic mathematics and vectors'                => 'Units and Measurements, Basic Mathematics and Vectors',
        'vectors and force components'                 => 'Units and Measurements, Basic Mathematics and Vectors',
        'kinematics'                                   => 'Motion in a Straight Line',
        'motion in 1d'                                 => 'Motion in a Straight Line',
        'motion in a plane'                            => 'Motion in a Plane and Relative Motion',
        'projectile motion'                            => 'Motion in a Plane and Relative Motion',
        'laws of motion'                               => 'Laws of Motion and Friction',
        'newtons laws of motion'                       => 'Laws of Motion and Friction',
        'work energy power'                            => 'Work, Energy and Power',
        'work energy and power'                        => 'Work, Energy and Power',
        'centre of mass'                               => 'Centre of Mass, Collisions and Momentum',
        'rotational dynamics'                          => 'Rotational Motion',
        'properties of matter'                         => 'Mechanical Properties of Solids',
        'thermodynamics'                               => 'Kinetic Theory of Gases and Thermodynamics',
        'ktg and thermodynamics'                       => 'Kinetic Theory of Gases and Thermodynamics',
        'oscillations'                                 => 'Simple Harmonic Motion',
        'shm waves'                                    => 'Simple Harmonic Motion',
        'shm and waves'                                => 'Simple Harmonic Motion',
        // Physics Class 12
        'moving charges magnetism'                     => 'Magnetic Effect of Current',
        'moving charges and magnetism'                 => 'Magnetic Effect of Current',
        'magnetism'                                    => 'Magnetic Effect of Current',
        'emi ac'                                       => 'Alternating Current and Electromagnetic Waves',
        'emi and ac'                                   => 'Alternating Current and Electromagnetic Waves',
        'alternating current'                          => 'Alternating Current and Electromagnetic Waves',
        'electromagnetic waves'                        => 'Alternating Current and Electromagnetic Waves',
        'ray optics'                                   => 'Ray Optics and Optical Instruments',
        'dual nature of matter'                        => 'Modern Physics',
        'atoms'                                        => 'Modern Physics',
        'nuclei'                                       => 'Modern Physics',
        'semiconductors'                               => 'Semiconductor Electronics',
        'semiconductor and communication systems'      => 'Semiconductor Electronics',
        'electronic devices'                           => 'Semiconductor Electronics',
        // Chemistry Class 11 (including legacy typo mappings)
        'basic concepts'                               => 'Some Basic Concepts of Chemistry',
        'some basic concepts'                          => 'Some Basic Concepts of Chemistry',
        'mole concept'                                 => 'Some Basic Concepts of Chemistry',
        'periodic classification'                      => 'Classification of Elements and Periodicity in Properties',
        'classification of elements'                   => 'Classification of Elements and Periodicity in Properties',
        'chemical bonding'                             => 'Chemical Bonding and Molecular Structure',
        'thermodynamics chemistry'                     => 'Chemical Thermodynamics',
        'chemical equillibrium'                        => 'Chemical Equilibrium',
        'chemical equilibrium'                         => 'Chemical Equilibrium',
        'equilibrium'                                  => 'Chemical Equilibrium',
        'ionic equillibrium'                           => 'Ionic Equilibrium',
        'ionic equilibrium'                            => 'Ionic Equilibrium',
        'organic chemistry basics'                     => 'Organic Chemistry: Some Basic Principles and Techniques',
        'organic chemistry some basic principles'      => 'Organic Chemistry: Some Basic Principles and Techniques',
        'organic chemistry some basic principles and techniques' => 'Organic Chemistry: Some Basic Principles and Techniques',
        'general organic chemistry'                    => 'Organic Chemistry: Some Basic Principles and Techniques',
        'goc'                                          => 'Organic Chemistry: Some Basic Principles and Techniques',
        // Chemistry Class 12
        'p block elements'                             => 'The p-Block Elements',
        'd f block elements'                           => 'The d and f-Block Elements',
        'd and f block elements'                       => 'The d and f-Block Elements',
        'haloalkanes'                                  => 'Haloalkanes and Haloarenes',
        'alcohols ethers'                              => 'Alcohols, Phenols and Ethers',
        'alcohols phenols and ethers'                  => 'Alcohols, Phenols and Ethers',
        'aldehydes ketones'                            => 'Aldehydes, Ketones and Carboxylic Acids',
        'organic chemistry'                            => 'Aldehydes, Ketones and Carboxylic Acids',
        // Mathematics Class 11 & 12
        'sets functions'                               => 'Sets, Relations and Functions',
        'sets and functions'                           => 'Sets, Relations and Functions',
        'trigonometry'                                 => 'Trigonometric Functions',
        'complex numbers'                              => 'Complex Numbers and Quadratic Equations',
        'quadratic equations'                          => 'Complex Numbers and Quadratic Equations',
        'permutations combinations'                    => 'Permutations and Combinations',
        '3d geometry'                                  => 'Three Dimensional Geometry',
        'limits derivatives'                           => 'Limit and Derivatives',
        'limits and derivatives'                       => 'Limit and Derivatives',
        'inverse trig functions'                       => 'Inverse Trigonometric Functions',
        'matrices'                                     => 'Determinants and Matrices',
        'determinants'                                 => 'Determinants and Matrices',
        'matrices determinants'                        => 'Determinants and Matrices',
        'matrices and determinants'                    => 'Determinants and Matrices',
        'applications of derivatives'                  => 'Application of Derivatives',
        'applications of integrals'                    => 'Application of Integrals',
        'vectors 3d'                                   => 'Three Dimensional Geometry',
        'vectors and 3d'                               => 'Three Dimensional Geometry',
        // Biology Class 11 & 12
        'living world'                                 => 'The Living World',
        'cell biology'                                 => 'Cell: The Unit of Life',
        'cell cycle division'                          => 'Cell Cycle and Cell Division',
        'cell cycle and division'                      => 'Cell Cycle and Cell Division',
        'photosynthesis'                               => 'Photosynthesis in Higher Plants',
        'plant physiology'                             => 'Photosynthesis in Higher Plants',
        'plant growth development'                     => 'Plant Growth and Development',
        'breathing exchange of gases'                  => 'Breathing and Exchange of Gases',
        'body fluids circulation'                      => 'Body Fluids and Circulation',
        'human physiology'                             => 'Body Fluids and Circulation',
        'excretory products elimination'               => 'Excretory Products and Their Elimination',
        'locomotion movement'                          => 'Locomotion and Movement',
        'neural control coordination'                  => 'Neural Control and Coordination',
        'chemical coordination integration'            => 'Chemical Coordination and Integration',
        'reproduction'                                 => 'Sexual Reproduction in Flowering Plants',
        'principles of inheritance variation'          => 'Principles of Inheritance and Variation',
        'genetics evolution'                           => 'Principles of Inheritance and Variation',
        'genetics and evolution'                       => 'Principles of Inheritance and Variation',
        'human health disease'                         => 'Human Health and Disease',
        'biology in human welfare'                     => 'Human Health and Disease',
        'biotechnology'                                => 'Biotechnology: Principles and Processes',
        'biotechnology principles processes'           => 'Biotechnology: Principles and Processes',
        'biotechnology its applications'               => 'Biotechnology and Its Applications',
        'organisms populations'                        => 'Organisms and Populations',
        'ecology'                                      => 'Organisms and Populations',
        'biodiversity conservation'                    => 'Biodiversity and Conservation',
    ];

    /**
     * Normalize exam identifier to 'JEE_MAIN', 'JEE_ADVANCED', or 'NEET'.
     * Maps generic 'JEE' to 'JEE_MAIN' by default while keeping 'JEE_ADVANCED' distinct.
     */
    public static function normalizeExamKey(string $exam, string $subject = ''): string {
        $u = strtoupper(trim($exam));
        if (str_contains($u, 'NEET')) {
            return 'NEET';
        }
        if (str_contains($u, 'ADV')) {
            return 'JEE_ADVANCED';
        }
        if (str_contains($u, 'JEE')) {
            return 'JEE_MAIN';
        }
        $sNorm = self::normalizeSubjectKey($subject);
        if ($sNorm === 'Biology') {
            return 'NEET';
        }
        return 'JEE_MAIN';
    }

    /**
     * Normalize subject identifier to 'Physics', 'Chemistry', 'Mathematics', or 'Biology'.
     */
    public static function normalizeSubjectKey(string $subject): string {
        $s = strtolower(trim($subject));
        if ($s === 'math' || $s === 'maths' || str_contains($s, 'mathemat')) {
            return 'Mathematics';
        }
        if ($s === 'bio' || str_contains($s, 'biolog')) {
            return 'Biology';
        }
        if (str_contains($s, 'phys')) {
            return 'Physics';
        }
        if (str_contains($s, 'chem')) {
            return 'Chemistry';
        }
        return ucfirst($s);
    }

    /**
     * Classify Pareto 80/20 Yield Tier from normalized percentage or NEET Biology question count.
     *
     * @return array{yield_tier:string,yield_label:string,yield_short:string}
     */
    public static function classifyYieldTier(?float $normalizedWeightage, ?int $rawQuestionCount = null): array {
        if ($normalizedWeightage === null || $normalizedWeightage <= 0) {
            return [
                'yield_tier'  => 'UNAVAILABLE',
                'yield_label' => 'Weightage unavailable',
                'yield_short' => '',
            ];
        }
        $isHigh = ($rawQuestionCount !== null)
            ? ($rawQuestionCount >= 4)
            : ($normalizedWeightage >= 5.5);
        if ($isHigh) {
            return [
                'yield_tier'  => 'HIGH_YIELD',
                'yield_label' => 'High-Yield Core (80/20 Pareto)',
                'yield_short' => 'High-Yield',
            ];
        }
        $isCore = ($rawQuestionCount !== null)
            ? ($rawQuestionCount >= 3)
            : ($normalizedWeightage >= 3.5);
        if ($isCore) {
            return [
                'yield_tier'  => 'CORE_YIELD',
                'yield_label' => 'Core Exam Pillar',
                'yield_short' => 'Core',
            ];
        }
        return [
            'yield_tier'  => 'FOUNDATIONAL_YIELD',
            'yield_label' => 'Foundational Topic',
            'yield_short' => 'Foundational',
        ];
    }

    /**
     * Normalize chapter string for robust matching.
     */
    public static function normalizeChapterName(string $name): string {
        $cleaned = preg_replace('/^\s*\d+[\s\.\-\:]*/', '', $name);
        $cleaned = strtolower(trim((string) preg_replace('/[^a-zA-Z0-9]+/', ' ', (string) $cleaned)));
        return $cleaned;
    }

    /**
     * Lookup authoritative weightage for a given Exam, Class, Subject, and Chapter Name.
     */
    public static function getWeightage(string $exam, string $classKey, string $subject, string $chapterName): array {
        $subjNorm = self::normalizeSubjectKey($subject);
        $examNorm = self::normalizeExamKey($exam, $subjNorm);
        $classNorm = (strpos($classKey, '11') !== false) ? 'Class 11' : ((strpos($classKey, '12') !== false) ? 'Class 12' : $classKey);

        $fallback = [
            'weightage_available'    => false,
            'normalized_weightage'   => null,
            'raw_question_count'     => null,
            'weightage_label'        => 'Weightage unavailable',
            'source_metric'          => 'none',
            'matched_chapter'        => null,
            'yield_tier'             => 'UNAVAILABLE',
            'yield_label'            => 'Weightage unavailable',
            'yield_short'            => '',
            'dataset_version'        => self::DATASET_VERSION,
            'source_citation'        => self::DATASET_CITATION,
            'is_verified'            => false,
            'is_planning_assumption' => true,
        ];

        $rawExamUpper = strtoupper(trim($exam));
        if (str_contains($rawExamUpper, 'NEET') && !str_contains($rawExamUpper, 'JEE') && $subjNorm === 'Mathematics') {
            return $fallback;
        }
        if (str_contains($rawExamUpper, 'JEE') && !str_contains($rawExamUpper, 'NEET') && $subjNorm === 'Biology') {
            return $fallback;
        }

        if (!isset(self::$dataset[$examNorm][$classNorm][$subjNorm])) {
            return $fallback;
        }

        $subjectMap = self::$dataset[$examNorm][$classNorm][$subjNorm];
        $targetNormalized = self::normalizeChapterName($chapterName);

        $matchedKey = null;
        $matchedValue = null;

        // 1. Exact match
        if (isset($subjectMap[$chapterName])) {
            $matchedKey = $chapterName;
            $matchedValue = $subjectMap[$chapterName];
        } else {
            // 2. Normalized string match
            foreach ($subjectMap as $key => $val) {
                if (self::normalizeChapterName($key) === $targetNormalized) {
                    $matchedKey = $key;
                    $matchedValue = $val;
                    break;
                }
            }
            // 3. Canonical alias map (handles legacy typos & abbreviations)
            if ($matchedValue === null && $targetNormalized !== '' && isset(self::$normalizedAliases[$targetNormalized])) {
                $aliasTarget = self::$normalizedAliases[$targetNormalized];
                if (isset($subjectMap[$aliasTarget])) {
                    $matchedKey = $aliasTarget;
                    $matchedValue = $subjectMap[$aliasTarget];
                }
            }
        }

        if ($matchedValue === null) {
            return $fallback;
        }

        // Percentage Weightage (Physics, Chemistry, Mathematics)
        if (is_numeric($matchedValue)) {
            $pct = (float) $matchedValue;
            $yield = self::classifyYieldTier($pct, null);
            return [
                'weightage_available'    => true,
                'normalized_weightage'   => $pct,
                'raw_question_count'     => null,
                'weightage_label'        => sprintf('%.2f%%', $pct),
                'source_metric'          => 'percentage',
                'matched_chapter'        => $matchedKey,
                'yield_tier'             => $yield['yield_tier'],
                'yield_label'            => $yield['yield_label'],
                'yield_short'            => $yield['yield_short'],
                'dataset_version'        => self::DATASET_VERSION,
                'source_citation'        => self::DATASET_CITATION,
                'is_verified'            => self::IS_VERIFIED_EXAM_FACT,
                'is_planning_assumption' => true,
            ];
        }

        // Question Count (NEET Biology normalized across the exact 90-question NEET Biology paper)
        if (is_array($matchedValue) && isset($matchedValue['questions'])) {
            $qCount = (int) $matchedValue['questions'];
            $normalizedPct = round(($qCount / self::NEET_BIO_COMBINED_TOTAL_QUESTIONS) * 100, 3);
            $yield = self::classifyYieldTier($normalizedPct, $qCount);

            return [
                'weightage_available'    => true,
                'normalized_weightage'   => $normalizedPct,
                'raw_question_count'     => $qCount,
                'weightage_label'        => sprintf('%d Qs (%.1f%%)', $qCount, $normalizedPct),
                'source_metric'          => 'question_count',
                'matched_chapter'        => $matchedKey,
                'yield_tier'             => $yield['yield_tier'],
                'yield_label'            => $yield['yield_label'],
                'yield_short'            => $yield['yield_short'],
                'dataset_version'        => self::DATASET_VERSION,
                'source_citation'        => self::DATASET_CITATION,
                'is_verified'            => self::IS_VERIFIED_EXAM_FACT,
                'is_planning_assumption' => true,
            ];
        }

        return $fallback;
    }

    /**
     * Resolve chapter weightage across Class 11 and Class 12 when class level is not known by caller.
     */
    public static function getWeightageAcrossClasses(string $exam, string $subject, string $chapterName): array {
        $w11 = self::getWeightage($exam, 'Class 11', $subject, $chapterName);
        if (!empty($w11['weightage_available'])) {
            $w11['matched_class'] = 'Class 11';
            return $w11;
        }
        $w12 = self::getWeightage($exam, 'Class 12', $subject, $chapterName);
        if (!empty($w12['weightage_available'])) {
            $w12['matched_class'] = 'Class 12';
            return $w12;
        }
        $w11['matched_class'] = null;
        return $w11;
    }

    /**
     * Get all available chapters for an Exam, Class, and Subject with weightages.
     */
    public static function getSubjectDataset(string $exam, string $classKey, string $subject): array {
        $subjNorm = self::normalizeSubjectKey($subject);
        $examNorm = self::normalizeExamKey($exam, $subjNorm);
        $classNorm = (strpos($classKey, '11') !== false) ? 'Class 11' : ((strpos($classKey, '12') !== false) ? 'Class 12' : $classKey);

        return self::$dataset[$examNorm][$classNorm][$subjNorm] ?? [];
    }

    /**
     * Compute subject-level percentage sum (and Biology question count) across Class 11 + Class 12.
     *
     * @return array{exam:string, subject:string, chapter_count:int, total_weightage_pct:float, total_questions:?int}
     */
    public static function getSubjectTotals(string $exam, string $subject): array {
        $subjNorm = self::normalizeSubjectKey($subject);
        $examNorm = self::normalizeExamKey($exam, $subjNorm);

        $pctSum   = 0.0;
        $qSum     = 0;
        $hasQs    = false;
        $count    = 0;

        foreach (['Class 11', 'Class 12'] as $cls) {
            $rows = self::$dataset[$examNorm][$cls][$subjNorm] ?? [];
            foreach ($rows as $chap => $val) {
                $count++;
                $w = self::getWeightage($examNorm, $cls, $subjNorm, $chap);
                $pctSum += (float) ($w['normalized_weightage'] ?? 0.0);
                if ($w['raw_question_count'] !== null) {
                    $hasQs = true;
                    $qSum += (int) $w['raw_question_count'];
                }
            }
        }

        return [
            'exam'                => $examNorm,
            'subject'             => $subjNorm,
            'chapter_count'       => $count,
            'total_weightage_pct' => round($pctSum, 3),
            'total_questions'     => $hasQs ? $qSum : null,
        ];
    }

    /**
     * Build full enriched chapter & weightage catalog for an exam stream ('JEE_MAIN', 'JEE_ADVANCED', 'JEE', 'NEET', or 'ALL').
     *
     * @return array<string, array<string, array<int, array<string, mixed>>>>
     */
    public static function getEnrichedCatalogForExam(string $exam = 'ALL'): array {
        $u = strtoupper(trim($exam));
        if (str_contains($u, 'NEET') && !str_contains($u, 'JEE')) {
            $subjects = ['Physics', 'Chemistry', 'Biology'];
            $defaultExam = 'NEET';
        } elseif (str_contains($u, 'ADV')) {
            $subjects = ['Physics', 'Chemistry', 'Mathematics'];
            $defaultExam = 'JEE_ADVANCED';
        } elseif (str_contains($u, 'JEE') && !str_contains($u, 'NEET')) {
            $subjects = ['Physics', 'Chemistry', 'Mathematics'];
            $defaultExam = 'JEE_MAIN';
        } else {
            $subjects = ['Physics', 'Chemistry', 'Mathematics', 'Biology'];
            $defaultExam = 'ALL';
        }

        $master = ChapterPriorityEngine::getMasterChaptersList();
        $out = [];
        foreach ($subjects as $subj) {
            $out[$subj] = ['Class 11' => [], 'Class 12' => []];
            $lookupExam = ($defaultExam === 'ALL') ? ($subj === 'Biology' ? 'NEET' : 'JEE_MAIN') : $defaultExam;
            foreach (['Class 11', 'Class 12'] as $cls) {
                $chList = $master[$cls][$subj] ?? [];
                foreach ($chList as $idx => $numberedChap) {
                    $cleanTitle = (string) preg_replace('/^\s*\d+[\s\.\-\:]*/', '', $numberedChap);
                    $wInfo = self::getWeightage($lookupExam, $cls, $subj, $numberedChap);
                    $out[$subj][$cls][] = [
                        'order'                => $idx + 1,
                        'numbered_title'       => $numberedChap,
                        'clean_title'          => $cleanTitle,
                        'class_level'          => $cls,
                        'subject'              => $subj,
                        'chap_id'              => md5($cls . '_' . $subj . '_' . $numberedChap),
                        'weightage_available'  => $wInfo['weightage_available'],
                        'normalized_weightage' => $wInfo['normalized_weightage'],
                        'raw_question_count'   => $wInfo['raw_question_count'],
                        'weightage_label'      => $wInfo['weightage_label'],
                        'yield_tier'           => $wInfo['yield_tier'],
                        'yield_label'          => $wInfo['yield_label'],
                        'yield_short'          => $wInfo['yield_short'],
                    ];
                }
            }
        }
        return $out;
    }
}
