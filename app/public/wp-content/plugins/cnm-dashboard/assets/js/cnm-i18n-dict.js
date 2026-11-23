/**
 * CNM Student Dashboard — Conversational Hinglish Dictionary (EN -> Hinglish)
 *
 * Strictly follows the Conversational Hinglish Charter:
 * - Natural Devanagari Hindi grammar + everyday English study terms
 *   (Study Plan, Task, Revision, Concept, Lecture, Practice, Drill, Chapter,
 *   Topic, Formula, Doubt, Timer, Focus Block, Mock Test, Streak, Marks, Rank,
 *   Reset, Submit, Save, Profile).
 * - ZERO textbook/rare Shuddh-Hindi words.
 * - Strictly data-only (zero DOM manipulation or HTML strings).
 */
(function (root) {
    'use strict';

    var exact = {
        // =====================================================================
        // 1. GLOBAL SHELL, HEADER, SIDEBAR, SEARCH & NAVIGATION
        // =====================================================================
        'EXAM PREP': 'EXAM PREP',
        'MAIN DASHBOARD': 'मुख्य DASHBOARD',
        'WORKSPACE': 'WORKSPACE',
        'Today': 'आज (Today)',
        'Learn (RECONNECT)': 'Concept सीखें (RECONNECT)',
        'Practice (REINFORCE)': 'Practice करें (REINFORCE)',
        'Strategy (REFOCUS)': 'Strategy व Plan (REFOCUS)',
        'Mindset (REWIRE)': 'Mindset (REWIRE)',
        'Exam Testing (RISE)': 'Mock Testing (RISE)',
        'Live sessions': 'Live Classes',
        'Live Sessions': 'Live Classes',
        'Support': 'मदद व Guide',
        'My programs': 'मेरे Programs',
        'My Programs': 'मेरे Programs',
        'All My Programs': 'मेरे सभी Programs',
        'Programs': '5R कोर्स',
        'Profile': 'प्रोफ़ाइल',
        'Sign Out': 'लॉग आउट',
        'Sign out': 'लॉग आउट',
        'Back to dashboard': 'Dashboard पर वापस',
        'Back to Dashboard': 'Dashboard पर वापस',
        'Search': 'खोजें',
        'Search topics or tools...': 'Topics या tools खोजें...',
        'Search chapters, practice sets, or study tools…': 'Chapters, practice sets या study tools खोजें…',
        'Search chapters, practice sets, or study tools...': 'Chapters, practice sets या study tools खोजें...',
        'Workspace / Today': 'Workspace / आज',
        'Workspace / Learn': 'Workspace / Concept सीखें',
        'Workspace / Practice & tests': 'Workspace / Practice और Tests',
        'Workspace / Plan & revise': 'Workspace / Plan और Revision',
        'Workspace / Support': 'Workspace / मदद व Guide',
        'Workspace / My programs': 'Workspace / मेरे Programs',
        'Workspace / Profile & Settings': 'Workspace / Profile और Settings',
        'JEE & NEET Preparation': 'JEE और NEET तैयारी',

        // Program Dropdown Subtitles
        'Concept foundations & lectures': 'Concept की मजबूत नींव और Lectures',
        'Practice sets & topic map': 'Practice sets और Topic Map',
        'Strategy, planning & missions': 'Strategy, Study Plan और Daily Missions',
        'Mindset & study consistency': 'Mindset और पढ़ाई की consistency',
        'Full-length mock tests & debrief': 'Full-length Mock Tests और Test Review',
        'See all 5 programs & status': 'सभी 5 Programs और status देखें',

        // Sidebar Program Sub-Navs (RECONNECT, REINFORCE, REFOCUS, REWIRE, RISE)
        'Courses': 'Courses',
        'Course Outline': 'Course Outline',
        'Outline': 'Outline',
        'Library': 'Library',
        'Revisit List': 'Revisit List',
        'My Revisit List': 'मेरी Revisit List',
        'Concept Doubts': 'Concept सवाल',
        'Topic Map': 'Topic Map',
        'Problem Map': 'Problem Map',
        'Drills': 'Drills',
        'Speed Drills': 'Speed Drills',
        'Reassessments': 'Re-test अभ्यास',
        'Resources': 'Study सामग्री',
        'Execution Doubts': 'Practice सवाल',
        'Overview': 'मुख्य झलक',
        'Home': 'होम',
        'Rank Snapshot': 'Rank स्थिति',
        '90-Day Blueprint': '90-दिन का Plan',
        'Weekly Planner': 'साप्ताहिक Planner',
        'Daily Missions': 'आज के Missions',
        'Focus Blocks': 'Focus Timer',
        'Mock Autopsy': 'Mock Review',
        'Weekly Review': 'साप्ताहिक Review',
        'Strategy Sessions': 'Strategy क्लासेस',
        'Progress & Wins': 'Progress और Wins',
        'Mindset Home': 'Mindset होम',
        'Reflection Logs': 'Reflection डायरी',
        'Study Contracts': 'पढ़ाई के नियम',
        'Study Reset': 'Study Reset',
        'Mock Tests': 'Mock Tests',
        'Exam Cockpit': 'Exam हॉल',
        'Analytics': 'Analytics',
        'Test Autopsy': 'Test Autopsy',
        'Exam Plan': 'Exam Plan',
        'Results': 'Results',
        'Plan': 'Plan',
        'Progress': 'Progress',

        // =====================================================================
        // 2. TODAY PAGE & PRIORITY QUEUE
        // =====================================================================
        "TODAY'S PLAN": 'आज का PLAN',
        "TODAY’S PLAN": 'आज का PLAN',
        "Today's Study Plan": 'आज का Study Plan',
        "Today’s Study Plan": 'आज का Study Plan',
        'GETTING STARTED': 'शुरुआत करें',
        'UP NEXT': 'अगला STEP',
        'NEXT STEP': 'अगला STEP',
        'High Focus': 'तेज़ Focus',
        'Balanced': 'सामान्य',
        'Light Day': 'हल्का दिन',
        'Start #1 →': '#1 शुरू करें →',
        'Go →': 'खोलें →',
        'Start →': 'शुरू करें →',
        'Open →': 'खोलें →',
        'Continue →': 'आगे बढ़ें →',
        'Resume →': 'जारी रखें →',
        'WELCOME BACK': 'वापसी पर स्वागत है',
        'Start today with a short 15-minute light study block.': 'आज एक छोटे 15-मिनट के हल्के Study Block से शुरुआत करें।',
        'Start 15-Min Light Plan →': '15-मिनट का हल्का Plan शुरू करें →',
        'DAILY CHECKLIST': 'आज की CHECKLIST',
        "Today's Plan": 'आज का Plan',
        "Today’s Plan": 'आज का Plan',
        'Adjust today ↗': 'आज का Plan बदलें ↗',
        'Adjust today': 'आज का Plan बदलें',
        'Optional': 'Optional (अगर समय मिले)',
        'Priority Task (15–25m)': 'आज का मुख्य Task (15–25m)',
        'Priority task complete for today.': 'आज का मुख्य Task पूरा हो गया।',
        'You can stop here or add another short block later.': 'आप यहीं रुक सकते हैं या बाद में एक छोटा Block जोड़ सकते हैं।',
        'Light Day plan: complete this 1 priority task (15–25 min).': 'हल्का दिन Plan: बस यह 1 मुख्य Task पूरा करें (15–25 min)।',
        'Finish this single task to keep your daily study habit going.': 'रोज़ पढ़ने की आदत बनाए रखने के लिए यह एक Task पूरा करें।',
        'Light Day plan: focus on your top priority task (15–25 min).': 'हल्का दिन Plan: सिर्फ अपने सबसे ज़रूरी Task पर ध्यान दें (15–25 min)।',
        'Other tasks are dimmed below so you can finish one task cleanly.': 'बाकी Tasks नीचे हल्के कर दिए गए हैं ताकि आप एक काम आराम से पूरा करें।',
        'High Focus selected': 'High Focus चुना गया',
        'Balanced pace selected': 'Balanced pace चुना गया',
        'Light Day selected': 'हल्का दिन चुना गया',
        'Pace updated': 'Pace update हो गया',
        'Task marked complete': 'Task पूरा mark हुआ',
        'Task reopened': 'Task फिर से खुला',
        'Read-only observer view.': 'Read-only view (बदलाव बंद हैं)।',

        // Today Cards (Marks Recovery, Doubts Summary, Quick Links, Revision)
        'MARKS YOU CAN RECOVER': 'MARKS जो आप बढ़ा सकते हैं',
        'Marks You Can Recover': 'Marks जो आप बढ़ा सकते हैं',
        'RECENT DOUBTS': 'हाल के DOUBTS',
        'Your Doubts': 'आपके Doubts',
        'Open Concept Doubts →': 'Concept Doubts खोलें →',
        'Open Execution Doubts →': 'Execution Doubts खोलें →',
        'Concept Doubts (RECONNECT)': 'Concept Doubts (RECONNECT)',
        'Execution Doubts (REINFORCE)': 'Execution Doubts (REINFORCE)',
        'Ask about lecture theory, formulas, and lesson concepts': 'Lecture theory, formulas और lesson concepts के बारे में पूछें',
        'Ask about practice problems, solution steps, and DPPs': 'Practice questions, solution steps और DPPs के बारे में पूछें',
        'REVISION QUEUE': 'REVISION QUEUE',
        'Due for Revision': 'आज के Revision Topics',
        'Spaced Recall': 'Spaced Recall',
        'Review now →': 'अभी Revise करें →',
        'Start Revision →': 'Revision शुरू करें →',
        'No tasks scheduled for today yet.': 'आज के लिए अभी कोई Task set नहीं है।',
        'No overdue tasks': 'कोई pending task नहीं',
        'All caught up!': 'सब पूरा हो चुका है!',
        'Building Pace': 'रफ़्तार बन रही है',
        'Complete 1 mock or 3 study days to see rank projection': 'Rank projection देखने के लिए 1 Mock Test या 3 दिन की पढ़ाई पूरी करें',

        // =====================================================================
        // 3. SUPPORT & 5R STUDY GUIDE HUB
        // =====================================================================
        'SUPPORT & STUDY GUIDE': 'मदद व STUDY GUIDE',
        'How to Use Your 5R Study Tools': 'अपने 5R Study Tools को किस क्रम में इस्तेमाल करें',
        'Which program to use at each stage of study, plus quick tools when you hit a block.': 'पढ़ाई के हर चरण में कौन-सा Program इस्तेमाल करें, और अटकने पर तुरंत मदद के tools।',
        '5R Study Sequence': '5R Study का क्रम',
        'Study Reset Tools': 'Study Reset Tools',
        'Where should I go right now?': 'अभी मुझे कहाँ जाना चाहिए?',
        'Quick Finder': 'तुरंत रास्ता खोजें',
        'I did not understand a concept in a lecture': 'मुझे Lecture का कोई Concept समझ नहीं आया',
        'I am stuck on a practice problem or DPP step': 'मैं Practice question या DPP के किसी step पर अटक गया हूँ',
        'I want to plan my week or see today’s priority tasks': 'मुझे अपना हफ़्ता Plan करना है या आज के ज़रूरी Tasks देखने हैं',
        'I feel overwhelmed, distracted, or low on energy': 'मेरा मन भटक रहा है या आज energy कम लग रही है',
        'I want to take a full-length mock test or analyze mistakes': 'मुझे Full-length Mock Test देना है या गलतियाँ देखनी हैं',
        'Open RECONNECT Concept Doubts →': 'RECONNECT Concept Doubts खोलें →',
        'Open REINFORCE Execution Doubts →': 'REINFORCE Execution Doubts खोलें →',
        'Open REFOCUS Planner →': 'REFOCUS Planner खोलें →',
        'Open REWIRE Reset →': 'REWIRE Reset खोलें →',
        'Open RISE Mock Tests →': 'RISE Mock Tests खोलें →',

        // =====================================================================
        // 4. MY PROGRAMS, LIVE SESSIONS, PROFILE SETTINGS
        // =====================================================================
        'YOUR 5 STUDY PROGRAMS': 'आपके 5 STUDY PROGRAMS',
        'Enrolled Courses': 'आपके Courses',
        'Browse modules and explore course outlines.': 'Modules देखें और Course Outline खोलें।',
        'CONTINUE LEARNING': 'पढ़ाई जारी रखें',
        'START LEARNING': 'पढ़ाई शुरू करें',
        'Resume lesson →': 'Lesson जारी रखें →',
        'Start lesson →': 'Lesson शुरू करें →',
        'STUDY PROFILE & PREFERENCES': 'STUDY PROFILE और SETTINGS',
        'Dashboard Language': 'Dashboard की भाषा',
        'Switch between English and Conversational Hinglish (Devanagari).': 'English और आसान Hinglish (हिंदी) के बीच कभी भी बदलें।',
        'TARGET EXAM & GOAL': 'TARGET EXAM और GOAL',
        'TARGET EXAM WINDOW': 'TARGET EXAM समय',
        'STUDY SOUND EFFECTS': 'STUDY SOUND EFFECTS',
        'DEFAULT LECTURE PLAYBACK SPEED': 'DEFAULT LECTURE SPEED',
        'Save Changes': 'Save करें',
        'Save Preferences': 'Settings Save करें',
        'Save': 'Save करें',
        'Cancel': 'रद्द करें',
        'Close': 'बंद करें',
        'Submit': 'Submit करें',
        'Loading...': 'लोड हो रहा है...',
        'Upcoming Live Sessions': 'आने वाली Live Classes',
        'Join Live Session': 'Live Class Join करें',
        'Watch Recording': 'Recording देखें',
        'No upcoming live sessions scheduled.': 'अभी कोई आने वाली Live Class तय नहीं है।',

        // =====================================================================
        // 5. COMMAND PALETTE / QUICK SEARCH
        // =====================================================================
        '60-Second Breathing Reset · 4-4-4-4': '60-सेकंड Breathing Reset · 4-4-4-4',
        'Inhale': 'साँस अंदर लें',
        'Hold': 'रोकें',
        'Exhale': 'साँस बाहर छोड़ें',
        'Breathe in slowly through your nose': 'नाक से धीरे-धीरे साँस अंदर लें',
        'Hold gently — shoulders relaxed': 'आराम से रोकें — कंधे ढीले रखें',
        'Release slowly through your mouth': 'मुँह से धीरे-धीरे साँस छोड़ें',
        'Rest empty — stay soft and still': 'शांत रहें और शरीर ढीला छोड़ें',
        '← Back to Search': '← Search पर वापस',
        '↻ Restart': '↻ फिर से शुरू करें',
        "Back to Today's Plan →": 'आज के Plan पर वापस →',
        'Keyboard Shortcuts': 'Keyboard Shortcuts',
        'Study shortcuts (auto-disabled while typing inside text inputs)': 'तेज़ Study shortcuts (टाइप करते समय अपने आप बंद रहते हैं)',
        'Quick Search': 'तेज़ Search',
        'Close Modal / View': 'Window बंद करें',
        '60s Breathe': '60s साँस Reset',
        '4-4-4-4 Pacer': '4-4-4-4 Timer',
        'Speed Drill': 'Speed Drill',
        '15-min focus plan': '15-मिनट का हल्का Plan',
        'Recent Pages': 'हाल में देखे गए Pages',
        'Instant Actions': 'तुरंत Actions',
        'Program Workspaces': 'Program Workspaces',
        'Quick Actions': 'तेज़ Actions',
        'Curriculum Shortcuts': 'Subject Shortcuts',
        'High Focus Pace': 'High Focus Pace',
        'Balanced Pace': 'Balanced Pace',
        'Light Day Plan': 'हल्का दिन Plan',
        '25-Minute Focus Block': '25-मिनट का Focus Block',
        '50-Minute Focus Block': '50-मिनट का Focus Block',
        '60-Second Breathing Reset': '60-सेकंड Breathing Reset',
        'REINFORCE Practice Drills': 'REINFORCE Practice Drills',
        'REWIRE Study Reset': 'REWIRE Study Reset',
        'Support & 5R Study Guide': 'मदद व 5R Study Guide',
        'Start 25m Focus Block': '25m Focus Block शुरू करें',
        'Launch 3-Minute Study Reset': '3-मिनट Study Reset शुरू करें',
        "Jump to Today's Next Mission": 'आज के अगले Mission पर जाएँ',
        'Open Problem Solving Topic Map': 'Problem Solving Topic Map खोलें',
        'Log Breakthrough Win': 'नई Win दर्ज करें',
        'Log Study Friction Bug': 'पढ़ाई की रुकावट दर्ज करें',
        'Open Rehearsal Autopsy': 'Mock Test Review खोलें',
        "Today's study summary": 'आज की पढ़ाई का सारांश',
        'Loading study summary…': 'पढ़ाई का सारांश लोड हो रहा है…',
        'Study summary unavailable right now': 'अभी सारांश उपलब्ध नहीं है',
        'Shortcuts': 'Shortcuts',
        'Navigate': 'ऊपर-नीचे',
        'Select': 'चुनें',

        // =====================================================================
        // 6. RECONNECT & REINFORCE DOUBTS HUBS + WORKSPACES
        // =====================================================================
        'Ask Concept Doubt': 'Concept Doubt पूछें',
        'Ask Execution Doubt': 'Execution Doubt पूछें',
        'Ask Execution Doubt →': 'Execution Doubt पूछें →',
        'Ask a Concept Doubt': 'Concept Doubt पूछें',
        'Ask an Execution Doubt': 'Execution Doubt पूछें',
        'Submit Doubt': 'Doubt Submit करें',
        'Submit Concept Doubt': 'Concept Doubt Submit करें',
        'Submit Execution Doubt': 'Execution Doubt Submit करें',
        'Open Lesson →': 'Lesson खोलें →',
        'Take Concept Check →': 'Concept Check दें →',
        'Open Practice Set →': 'Practice Set खोलें →',
        'Questions on theory, formulas, derivations, and lecture concepts.': 'Theory, formulas, derivations और lecture concepts से जुड़े सवाल।',
        'Questions on numerical steps, practice problems, DPPs, and drills.': 'Numerical steps, practice problems, DPPs और drills से जुड़े सवाल।',
        'Total Doubts': 'कुल Doubts',
        'Open Doubts': 'खुले Doubts',
        'Answered': 'जवाब मिल गया',
        'Resolved': 'हल हो गया',
        'All': 'सभी',
        'Open': 'खुले',
        'No concept doubts yet.': 'अभी कोई Concept Doubt नहीं पूछा गया है।',
        'No execution doubts yet.': 'अभी कोई Execution Doubt नहीं पूछा गया है।',
        'Write a follow-up reply...': 'आगे का सवाल या जवाब लिखें...',
        'Send Reply': 'जवाब भेजें',
        'Mark Resolved': 'Resolved मार्क करें',
        'Your Question': 'आपका सवाल',
        'Lesson / Topic': 'Lesson / Topic',
        'Select a lesson': 'Lesson चुनें',
        'Select a topic': 'Topic चुनें',
        'Checkpoint completed.': 'Checkpoint पूरा हो गया।',
        'NEXT PRACTICE STEP': 'अगला PRACTICE STEP',
        '⚡ PRACTICE SPEED & ACCURACY': '⚡ PRACTICE SPEED और ACCURACY',
        'Open REINFORCE Practice →': 'REINFORCE Practice खोलें →',
        'Explore Topic Map ↗': 'Topic Map देखें ↗',
        '+ Log Offline Test': '+ Offline Test जोड़ें',
        'Start Practice →': 'Practice शुरू करें →',
        'Start Drill →': 'Drill शुरू करें →',
        'Retry Incorrect': 'गलत सवाल फिर से करें',

        // =====================================================================
        // 7. REFOCUS (10 PAGES)
        // =====================================================================
        'Study Planner': 'Study Planner',
        'Intelligent Weekly Planner': 'साप्ताहिक Study Planner',
        'Open Fullscreen Weekly Planner →': 'पूरा Weekly Planner खोलें →',
        'One Task at a Time': 'एक बार में एक Task',
        'One Task at a Time: ON (Exit)': 'एक बार में एक Task: ON (बाहर निकलें)',
        'Daily Execution HUD': 'आज की प्रगति',
        'Allocated time': 'तय समय',
        'Recorded study time': 'दर्ज पढ़ाई का समय',
        'Completed': 'पूरे हुए',
        'Recorded Tests': 'दर्ज Tests',
        'No Completed Tests Yet': 'अभी कोई Test पूरा नहीं हुआ',
        'No completed tests ready for Mock Autopsy yet': 'Mock Autopsy के लिए अभी कोई पूरा Test नहीं है',
        'Complete an eligible REINFORCE practice assessment first.': 'पहले कोई REINFORCE Practice Test पूरा करें।',
        'Go to REINFORCE assessments': 'REINFORCE Tests पर जाएँ',
        'Review coverage': 'Review कितना हुआ',
        'Self-reported classifications reflect your review and do not alter your recorded test score.': 'आपका चुना हुआ कारण सिर्फ Review के लिए है — इससे आपका दर्ज Test Score नहीं बदलता।',
        'Marks lost from actual marking scheme': 'Marking Scheme से कटे Marks',
        'Marks-Recovery Conversion Funnel': 'Marks बढ़ाने का रास्ता',
        'Turn test slips into scheduled practice & verified reassessment': 'Test की गलतियों को Practice और Re-test में बदलें',
        '1. Mistakes Logged': '1. गलतियाँ दर्ज',
        '2. Root-Cause Tagged': '2. कारण पहचाना',
        '3. Practice Scheduled': '3. Practice तय',
        '4. Reassessed': '4. फिर से जाँचा',
        'Auto-saved': 'अपने आप Save हो गया',
        'Unrated chapters stay unrated until you rate them.': 'जिन Chapters को rate नहीं किया, वे unrated रहेंगे।',
        'Recommendations use assessed topics. Unrated topics remain unassessed.': 'सुझाव सिर्फ rated topics पर बनते हैं।',
        'Review Priorities': 'Priorities देखें',
        'ACTIVITY LOG': 'ACTIVITY LOG',
        'Rewards Earned & Reversals': 'मिले हुए Rewards',
        'Start Focus Block': 'Focus Block शुरू करें',
        'Pause': 'रोकें',
        'Resume': 'जारी रखें',
        'Complete Session': 'Session पूरा करें',
        'Weekly Reflection': 'साप्ताहिक Review',
        'Upcoming Strategy Sessions': 'आने वाले Strategy Sessions',
        'Book Strategy Session': 'Strategy Session Book करें',

        // =====================================================================
        // 8. REWIRE (4 PAGES) & RISE (6 PAGES)
        // =====================================================================
        'Reset completed.': 'Reset पूरा हो गया।',
        'Start Reset': 'Reset शुरू करें',
        'Save Reflection': 'Reflection Save करें',
        'Save Contract': 'Contract Save करें',
        'New Reflection': 'नया Reflection',
        'Private to student': 'सिर्फ आपके लिए Private',
        'Exam Practice: Rehearsals provide simulated exam practice with an exam-standard timer': 'Exam Practice: यहाँ असली Exam जैसे Timer के साथ Mock Tests की practice होती है',
        'Recorded Results': 'दर्ज Results',
        'Score Trend': 'Score का रुझान',
        'Recorded Results Baseline': 'दर्ज Results का आधार',
        'Recorded Student Results': 'दर्ज Student Results',
        'Verified Results': 'Verified Results',
        'Mock attempt saved.': 'Mock Test Save हो गया।',
        'Start Mock Test': 'Mock Test शुरू करें',
        'Start Rehearsal': 'Mock Test शुरू करें',
        'Submit Test': 'Test Submit करें',
        'Save & Next': 'Save करें और आगे बढ़ें',
        'Mark for Review': 'Review के लिए Mark करें',
        'Clear Response': 'जवाब हटाएँ',
        'Previous': 'पिछला',
        'Next': 'अगला',
        'Question Palette': 'सवालों की सूची',
        'Answered': 'जवाब दिया',
        'Not Answered': 'जवाब बाकी',
        'Not Visited': 'अभी नहीं देखा',
        'Marked for Review': 'Review के लिए Mark',
        'View Detailed Results': 'पूरा Result देखें',
        'Open Mock Autopsy →': 'Mock Autopsy खोलें →',

        // =====================================================================
        // 9. MICRO-REWARDS & TOASTS
        // =====================================================================
        'Anchor Win Locked ✓': 'आज का मुख्य Task पूरा ✓',
        'Task completed ✓': 'Task पूरा हुआ ✓',
        'Task recorded in your study plan.': 'Task आपके Study Plan में दर्ज हो गया।',
        'Memory Locked ✓': 'Revision दर्ज हो गया ✓',
        'Spaced recall interval updated cleanly.': 'अगले Revision का समय अपडेट हो गया।',
        'Study summary copied!': 'पढ़ाई का सारांश कॉपी हो गया!',

        // =====================================================================
        // 10. ARCH-HI-01 — COMPLETE COVERAGE FOR TODAY, SUPPORT, COURSES,
        //     DOUBTS, REFOCUS, REWIRE, REINFORCE & RISE SCREENS
        // =====================================================================
        // 10a. Today & Header
        'Weekly Review →': 'Weekly Review देखें →',
        'DEEP FOCUS': 'गहरा FOCUS',
        'Focus Sprint': 'Focus Sprint',
        'Choose a structured timebox for uninterrupted deliberate practice.': 'बिना रुकावट पढ़ाई के लिए एक तय Focus Block चुनें।',
        'Launch 50m Focus Block →': '50m Focus Block शुरू करें →',
        'Launch 50m Focus Block': '50m Focus Block शुरू करें',
        '28-Day Consistency & Rhythm Heatmap': '28-दिन की Consistency और Study Heatmap',
        'Recoverable Marks Vault & Target Trajectory': 'बढ़ाए जा सकने वाले Marks और Target Progress',
        'Expand ▾': 'खोलें ▾',
        'Collapse ▴': 'छुपाएँ ▴',
        'Expand': 'खोलें',
        'Collapse': 'छुपाएँ',

        // 10b. Support & 5R Study Guide
        'Which Program to Use & In What Order': 'कौन-सा Program कब और किस क्रम में इस्तेमाल करें',
        'Set Your Starting Point & Weekly Schedule': 'अपना Starting Point और Weekly Plan तय करें',
        'Study the Concept Before Solving': 'सवाल लगाने से पहले Concept समझें',
        'Practice Problems & Review Mistakes': 'Questions Practice करें और गलतियाँ सुधारें',
        'Stay Consistent on Tough Days': 'मुश्किल दिनों में भी पढ़ाई जारी रखें',
        'Take Timed Rehearsals & Review Errors': 'Timed Mock Test दें और गलतियों का Review करें',
        'Sets priorities by chapter strength and available hours.': 'Chapter की पकड़ और उपलब्ध समय के हिसाब से Priorities तय करता है।',
        'Builds conceptual clarity before timed practice.': 'Timed practice से पहले Concept की पक्की समझ बनाता है।',
        'Builds independent solving accuracy and speed.': 'खुद सवाल हल करने की speed और accuracy बढ़ाता है।',
        'Keeps daily study habits sustainable.': 'रोज़ पढ़ने की आदत को लगातार बनाए रखता है।',
        "Feeds mock errors directly into next week's plan and revision queue.": 'Mock Test की गलतियों को सीधे अगले हफ़्ते के Plan और Revision में जोड़ता है।',
        'Step 1: Open REFOCUS Strategy →': 'Step 1: REFOCUS Strategy खोलें →',
        'Step 2: Open RECONNECT Concepts →': 'Step 2: RECONNECT Concepts खोलें →',
        'Step 3: Open REINFORCE Practice →': 'Step 3: REINFORCE Practice खोलें →',
        'Step 4: Open REWIRE Mindset →': 'Step 4: REWIRE Mindset खोलें →',
        'Step 5: Open RISE Exam Cockpit →': 'Step 5: RISE Exam Cockpit खोलें →',
        'Where to Go for Common Situations': 'अलग-अलग स्थिति में कहाँ जाएँ',
        '"I need to decide what to study today"': '"मुझे तय करना है कि आज क्या पढ़ूँ"',
        '"A concept, derivation, or lecture step is unclear"': '"कोई Concept, derivation या lecture step समझ नहीं आया"',
        '"I am stuck on a practice problem or calculation step"': '"मैं Practice सवाल या calculation step पर अटक गया हूँ"',
        '"I feel exhausted or stuck getting started"': '"थकान लग रही है या पढ़ाई शुरू करने में दिक्कत है"',
        '"I lost marks to avoidable slips in a mock test"': '"Mock Test में छोटी गलतियों से Marks कट गए"',
        'Open Daily Missions →': 'Daily Missions खोलें →',
        'Open REWIRE →': 'REWIRE खोलें →',
        'Open RISE Autopsy →': 'RISE Test Review खोलें →',

        // 10c. RECONNECT Courses & Concept Doubts
        'Subject & Chapter Map': 'Subject और Chapter Map',
        'Concept Library': 'Concept Library',
        'Build a clear understanding': 'Concept की पक्की समझ बनाएँ',
        'Animated lessons, visual explanations and checks that help ideas make sense.': 'Animated lessons, visual explanations और checks जो हर Concept को आसान बनाते हैं।',
        'Study in a Focus Block': 'Focus Block में पढ़ें',
        'Start from 00:00': '00:00 से शुरू करें',
        'Revisit with a Purpose (Saved Moments & Doubts)': 'मकसद के साथ दोहराएँ (Saved Moments और Doubts)',
        'RECONNECT · THEORY & CONCEPTS': 'RECONNECT · THEORY और CONCEPTS',
        'Questions on theory, derivations, lecture moments, formulas, and concept visuals.': 'Theory, derivations, lecture moments, formulas और concept visuals से जुड़े सवाल।',
        'TOTAL QUESTIONS': 'कुल सवाल',
        'AWAITING REPLY': 'जवाब बाकी',
        'RESOLVED': 'हल हो गए',
        'RESOLVED BY STUDENT': 'Student द्वारा हल',
        'Reopen Question': 'सवाल फिर से खोलें',

        // 10d. REFOCUS Overview & Sidebar
        '← My workspace': '← मेरा Workspace',
        'My workspace': 'मेरा Workspace',
        'ASSESS & PLAN': 'जाँचें और PLAN बनाएँ',
        'EXECUTE': 'अमल करें',
        'REVIEW & IMPROVE': 'REVIEW और सुधार',
        'REFOCUS · OVERVIEW': 'REFOCUS · OVERVIEW',
        'Welcome to REFOCUS.': 'REFOCUS में स्वागत है।',
        'Build your plan from your real starting point.': 'अपनी असली तैयारी के स्तर से Study Plan बनाएँ।',
        'Set your starting point.': 'अपना Starting Point तय करें।',
        'Start with one subject. Rate a chapter at a time—you do not need to assess the whole syllabus now.': 'एक Subject से शुरू करें। एक-एक Chapter rate करें — अभी पूरा syllabus एक साथ करने की ज़रूरत नहीं है।',
        'Rate your topics.': 'अपने Topics को rate करें।',
        'Set weekly availability.': 'हफ़्ते के पढ़ाई के घंटे तय करें।',
        'Review your suggested plan.': 'अपना सुझाया हुआ Plan देखें।',
        'Choose your first subject →': 'अपना पहला Subject चुनें →',
        'Choose your first subject': 'अपना पहला Subject चुनें',
        'Save and return whenever you need.': 'Save करें और जब चाहें वापस आएँ।',
        'Your week at a glance': 'आपके हफ़्ते की झलक',
        'No plan yet.': 'अभी कोई Plan नहीं बना है।',
        'Your schedule will appear after you set your starting point.': 'Starting Point तय करने के बाद आपका Study Plan यहाँ दिखेगा।',
        'STRATEGY GUIDANCE': 'STRATEGY मार्गदर्शन',
        "Strategy guidance isn't available yet.": 'Strategy मार्गदर्शन अभी उपलब्ध नहीं है।',
        'No published REFOCUS lessons or upcoming live sessions are available.': 'अभी कोई REFOCUS lesson या आने वाली Live Class उपलब्ध नहीं है।',
        'Your wins and consistency will appear as you begin.': 'पढ़ाई शुरू करते ही आपकी Wins और Consistency यहाँ दिखने लगेंगी।',
        'More REFOCUS Execution Tools (25m Sprint, Daily Missions, Weekly Planner, Mock Autopsy)': 'अन्य REFOCUS Tools (25m Sprint, Daily Missions, Weekly Planner, Mock Autopsy)',
        'Refresh': 'Refresh करें',
        'My mentor': 'मेरे Mentor',
        'Your mentor': 'आपके Mentor',

        // 10e. REWIRE Mindset Workspace
        'Reflective Logs': 'Reflection डायरी',
        'Reset Tool': 'मन शांत करें (Reset)',
        'REWIRE · MINDSET & STUDY PATTERN': 'REWIRE · MINDSET और पढ़ाई की आदत',
        'Mindset Workspace': 'Mindset Workspace',
        'Mindset and study-pattern workspace for competitive preparation. Build a sustainable identity, deconstruct limiting beliefs, and cultivate steady consistency without burnout.': 'Exam तैयारी के लिए आपका Mindset Workspace — बिना थकान के रोज़ पढ़ाई की मजबूत आदत और आत्मविश्वास बनाएँ।',
        '[Private to student]': '[सिर्फ आपके लिए Private]',
        'Your personal reflections and journal entries are strictly private.': 'आपके personal reflections और notes पूरी तरह private हैं।',
        'Minimum Viable Day (MVD)': 'Minimum Viable Day (हल्का दिन)',
        'Inner Study Script': 'अपना Study Script',
        'Self-Definition Statement': 'अपना लक्ष्य कथन',
        'YOUR #1 MINDSET STEP RIGHT NOW': 'अभी का #1 MINDSET STEP',
        'One small, achievable action protects your learning rhythm and builds steady momentum.': 'एक छोटा और आसान कदम आपकी पढ़ाई की लय और momentum बनाए रखता है।',
        'Keeping a daily 15–30 min subject touch protects consistency. Hitting your chosen floor counts as real progress.': 'रोज़ 15–30 मिनट Subject से जुड़े रहने से consistency बनी रहती है — इतना भी असली प्रगति है।',
        'Go to Next MVD Block →': 'अगले Light Day Block पर जाएँ →',
        'Go to Next MVD Block': 'अगले Light Day Block पर जाएँ',
        'MENTAL ARMOR STUDIO · 10-SECOND CHECK-IN': 'MINDSET CHECK-IN · 10 सेकंड',
        'Mental Battery & Friction Check': 'Energy और शुरुआत की आसानी जाँचें',
        'A quick self-check, not a test or a score. Your taps stay on this device only and reset each day.': 'यह कोई Test या Score नहीं है — बस एक त्वरित check-in है जो सिर्फ आपके device पर रहता है।',
        'How charged do you feel right now?': 'अभी आपकी energy कैसी है?',
        'Tap a bar to check in. Any level is okay.': 'अपना level चुनें — कोई भी level ठीक है।',
        'How hard does starting feel?': 'पढ़ाई शुरू करना कितना मुश्किल लग रहा है?',
        'Smooth': 'आसान',
        'Sticky': 'थोड़ा अटका',
        'Heavy': 'भारी',
        'Pick one. There is no wrong answer.': 'कोई एक चुनें — इसमें कोई गलत जवाब नहीं है।',
        'Open my Minimum Viable Day →': 'मेरा हल्का दिन Plan खोलें →',
        'Open my Minimum Viable Day': 'मेरा हल्का दिन Plan खोलें',
        'My workspace so far': 'अब तक की आपकी प्रगति',
        'MVD pieces done today': 'आज पूरे हुए हल्के दिन के हिस्से',
        'Inner Study Script prompts reflected': 'Study Script के लिखे गए जवाब',
        'Identity pillars with proof': 'सबूत के साथ मजबूत आदतें',
        'Fill these in at your own pace. Nothing here expires.': 'अपनी सुविधा से भरें — यहाँ कुछ भी expire नहीं होता।',
        'Defining Your Minimum Viable Day (MVD)': 'अपना हल्का दिन (MVD) तय करें',
        'A flexible, self-compassionate baseline: Consistency without pressure. Choose your floor hours on low-energy or recovery days.': 'बिना दबाव के consistency: कम energy वाले दिनों के लिए अपने न्यूनतम पढ़ाई के घंटे चुनें।',
        'Today is an MVD Day': 'आज हल्का दिन (MVD) है',
        '⚙️ Customize Full vs. Floor Hours & Identity Shift Preview': '⚙️ सामान्य बनाम हल्के दिन के घंटे सेट करें',
        'The 4 MVD Components': 'हल्के दिन के 4 हिस्से',
        'Core Subject Revision': 'मुख्य Subject का Revision',
        'Mistake Correction': 'गलतियों का सुधार',
        'High-Value Input': 'ज़रूरी नया Concept',
        'Mindset Maintenance': 'Mindset और ध्यान',
        'Mark completed today': 'आज पूरा मार्क करें',
        'MVD Reflections or Daily Notes (Private)': 'आज के Notes या Reflection (Private)',
        'Save MVD Settings': 'Light Day Settings Save करें',

        // 10f. REINFORCE & Execution Doubts
        'Practice Home': 'Practice होम',
        'Topic & Practice Map': 'Topic और Practice Map',
        'Drills & Problems': 'Drills और सवाल',
        'Practice & Problem Solving': 'Practice और Problem Solving',
        'Move from passive study to active mastery through structured method, deliberate practice, and accuracy techniques.': 'सिर्फ पढ़ने से आगे बढ़ें — सही तरीके, लगातार practice और accuracy के साथ मजबूत पकड़ बनाएँ।',
        'YOUR #1 PRACTICE STEP RIGHT NOW': 'अभी का #1 PRACTICE STEP',
        'Resume Practice Set →': 'Practice Set जारी रखें →',
        'Resume Practice Set': 'Practice Set जारी रखें',
        'PRACTICE SETS SOLVED': 'हल किए Practice Sets',
        'QUESTIONS ATTEMPTED': 'हल किए सवाल',
        'FIRST-ATTEMPT ACCURACY': 'पहली बार की Accuracy',
        'MISTAKES IN REASSESSMENT': 'Re-test की गलतियाँ',
        'Continue Practice': 'Practice जारी रखें',
        'Resume Set →': 'Set जारी रखें →',
        'Resume Set': 'Set जारी रखें',
        '⚡ Practice Speed, Error DNA & 3-Subject Readiness Matrix': '⚡ Practice Speed, गलतियों का पैटर्न और 3-Subject तैयारी',
        'Questions on numerical calculations, formula execution, practice sets, and solving technique.': 'Numerical calculations, formula लगाने, practice sets और सवाल हल करने के तरीके से जुड़े सवाल।',
        'TOTAL PRACTICE DOUBTS': 'कुल Practice Doubts',
        'AWAITING GUIDANCE': 'जवाब बाकी',
        'No Execution Doubts Found': 'अभी कोई Execution Doubt नहीं है',
        'Stuck on a calculation step or numerical approach? Ask an execution question below to unlock your problem-solving flow.': 'किसी calculation step या numerical तरीके में अटक गए हैं? नीचे अपना सवाल पूछें।',
        '+ Ask First Execution Doubt': '+ पहला Execution Doubt पूछें',
        'Ask First Execution Doubt': 'पहला Execution Doubt पूछें',

        // 10g. RISE Exam Testing
        'Debrief & Analytics': 'Review और Analytics',
        'Autopsy & Synthesis': 'Test Review और सीख',
        'Exam-Day Plan': 'Exam-Day Plan',
        'Timed Exam Rehearsals': 'Timed Mock Tests',
        'Server-timed sectional and full-length exam rehearsals with authentic JEE/NEET marking. Build pacing, pressure tolerance, and stamina under authentic constraints.': 'असली JEE/NEET marking और Timer के साथ sectional व full-length Mock Tests — Exam की रफ़्तार और stamina बनाएँ।',
        'YOUR #1 EXAM REHEARSAL STEP RIGHT NOW': 'अभी का #1 MOCK TEST STEP',
        'Configure New Timed Rehearsal': 'नया Timed Mock Test सेट करें',
        'ACTIVE REHEARSAL TARGET': 'मौजूदा MOCK TEST लक्ष्य',
        'Start Timed Rehearsal': 'Timed Mock Test शुरू करें',
        '⚙️ Customize Rehearsal Blueprint, Duration & Environment Checklist': '⚙️ Mock Test का Pattern, समय और Checklist सेट करें',
        '📊 Explore What-If Rank Simulator, Score Trajectory & Past Rehearsal History': '📊 Rank Simulator, Score का रुझान और पुराने Mock Tests देखें'
    };

    var patterns = [
        // Dynamic Today subtitle: "1 planned task · 1 due for revision"
        {
            re: /^(\d+)\s+planned\s+tasks?\s*[·•]\s*(\d+)\s+due\s+for\s+revision$/i,
            hi: function (_, n, r) { return n + ' planned Task · ' + r + ' Revision बाकी है'; }
        },
        // "{n} of {m} tasks completed"
        {
            re: /^(\d+)\s+of\s+(\d+)\s+tasks?\s+completed$/i,
            hi: function (_, n, m) { return m + ' में से ' + n + ' Tasks पूरे हुए'; }
        },
        // "{n} / {m} done"
        {
            re: /^(\d+)\s*\/\s*(\d+)\s+done$/i,
            hi: function (_, n, m) { return n + ' / ' + m + ' पूरे'; }
        },
        // "{n} / {m} missions finished"
        {
            re: /^(\d+)\s*\/\s*(\d+)\s+missions?\s+finished$/i,
            hi: function (_, n, m) { return n + ' / ' + m + ' Missions पूरे हुए'; }
        },
        // "After #1: Show {n} optional bonus move(s) ▾"
        {
            re: /^After\s+#1:\s*Show\s+(\d+)\s+optional\s+bonus\s+moves?\s*([▾▼])?$/i,
            hi: function (_, n, arrow) { return '#1 के बाद: बाकी ' + n + ' optional Tasks देखें' + (arrow ? ' ' + arrow : ''); }
        },
        // "Hide {n} optional bonus move(s) ▴"
        {
            re: /^Hide\s+(\d+)\s+optional\s+bonus\s+moves?\s*([▴▲])?$/i,
            hi: function (_, n, arrow) { return 'बाकी ' + n + ' optional Tasks छुपाएँ' + (arrow ? ' ' + arrow : ''); }
        },
        // "Show {n} more queued tasks"
        {
            re: /^Show\s+(\d+)\s+more\s+queued\s+tasks?$/i,
            hi: function (_, n) { return 'बाकी ' + n + ' Tasks देखें'; }
        },
        // "⏱ ~{n} min total" or "~{n} min total"
        {
            re: /^(⏱\s*)?~?(\d+)\s*min\s+total$/i,
            hi: function (_, icon, n) { return (icon || '') + 'कुल ~' + n + ' min'; }
        },
        // "All ({n})", "Open ({n})", "Answered ({n})", "Resolved ({n})"
        {
            re: /^All\s*\((\d+)\)$/i,
            hi: function (_, n) { return 'सभी (' + n + ')'; }
        },
        {
            re: /^Open\s*\((\d+)\)$/i,
            hi: function (_, n) { return 'खुले (' + n + ')'; }
        },
        {
            re: /^Answered\s*\((\d+)\)$/i,
            hi: function (_, n) { return 'जवाब मिला (' + n + ')'; }
        },
        {
            re: /^Resolved\s*\((\d+)\)$/i,
            hi: function (_, n) { return 'हल हुए (' + n + ')'; }
        },
        // "{n}d Streak" / "{n}d streak" / "🔥 {n}d streak"
        {
            re: /^(🔥\s*)?(\d+)\s*d\s+streak$/i,
            hi: function (_, icon, n) { return (icon || '') + n + ' दिन की Streak'; }
        },
        // "{n}-day streak" / "{n} day streak"
        {
            re: /^(\d+)[\s-]days?\s+streak$/i,
            hi: function (_, n) { return n + ' दिन की Streak'; }
        },
        // "High-Yield Priorities Mapped: {n} chapters"
        {
            re: /^High-Yield\s+Priorities\s+Mapped:\s*(\d+)\s+chapters?$/i,
            hi: function (_, n) { return 'High-Yield Priorities चुनी गईं: ' + n + ' Chapters'; }
        },
        // "{n} eligible tests tracked"
        {
            re: /^(\d+)\s+eligible\s+tests?\s+tracked$/i,
            hi: function (_, n) { return n + ' Tests दर्ज हैं'; }
        },
        // "{n}s left" (breathing pacer)
        {
            re: /^(\d+)s\s+left$/i,
            hi: function (_, n) { return n + 's बाकी'; }
        },
        // "+{n} Marks unlockable"
        {
            re: /^\+(\d+)\s+Marks\s+unlockable$/i,
            hi: function (_, n) { return '+' + n + ' Marks बढ़ सकते हैं'; }
        },
        // "Good morning, {Name}" / "Good afternoon, {Name}" / "Good evening, {Name}"
        {
            re: /^Good\s+morning,\s*(.+)$/i,
            hi: function (_, name) { return 'सुप्रभात, ' + name; }
        },
        {
            re: /^Good\s+afternoon,\s*(.+)$/i,
            hi: function (_, name) { return 'नमस्ते, ' + name; }
        },
        {
            re: /^Good\s+evening,\s*(.+)$/i,
            hi: function (_, name) { return 'शुभ संध्या, ' + name; }
        },
        // "Welcome back, {Name}"
        {
            re: /^Welcome\s+back,\s*(.+)$/i,
            hi: function (_, name) { return 'वापसी पर स्वागत है, ' + name; }
        },
        // "{n} questions reviewed"
        {
            re: /^(\d+)\s+questions?\s+reviewed$/i,
            hi: function (_, n) { return n + ' सवाल Review किए गए'; }
        },
        // "{n} min remaining"
        {
            re: /^~?(\d+)\s*min\s+remaining$/i,
            hi: function (_, n) { return '~' + n + ' min बाकी'; }
        },
        // "Discussion ({n})"
        {
            re: /^Discussion\s*\((\d+)\)$/i,
            hi: function (_, n) { return 'चर्चा (' + n + ')'; }
        },
        // "Complete Your Next Minimum Viable Day (MVD) Block ({n}/{m} done)"
        {
            re: /^Complete\s+Your\s+Next\s+Minimum\s+Viable\s+Day\s*\(MVD\)\s+Block\s*\((\d+)\s*\/\s*(\d+)\s+done\)$/i,
            hi: function (_, n, m) { return 'अपना अगला हल्का दिन (MVD) Block पूरा करें (' + n + '/' + m + ' पूरे)'; }
        },
        // "Launch {n}m Focus Block →"
        {
            re: /^Launch\s+(\d+)m\s+Focus\s+Block(\s*→)?$/i,
            hi: function (_, n, arrow) { return n + 'm Focus Block शुरू करें' + (arrow ? ' →' : ''); }
        }
    ];

    root.CNM_HINGLISH_DICT = {
        exact: exact,
        patterns: patterns
    };
})(window);
