# EduNexa / CASPA School OS - Project Context

## Project
- Local folder: C:\xampp\htdocs\Edunexa
- Stack: PHP, MySQL/MariaDB, HTML, CSS, JavaScript, Bootstrap
- Environment: XAMPP
- GitHub: https://github.com/code-it-122/Edunexa
- Last known pushed commit: f384327
- Database: Already created. Reuse the existing schema.
- Figma: [PASTE FIGMA LINK HERE]

## User roles
1. Admin
2. Principal
3. Teacher
4. Student
5. Parent

## Design requirements
Figma is the source of truth for screen layouts and UI.
Reuse the existing color palette, typography, navigation, components and responsive layouts.
Do not invent a new UI when a matching design exists.

## Non-negotiable rules
1. Inspect existing files before replacing anything.
2. Preserve config/config.php and existing database credentials.
3. Do not drop tables or recreate the database.
4. Do not rewrite completed modules unnecessarily.
5. Do not create duplicate pages, endpoints or shared components.
6. Follow existing file naming and coding conventions.
7. Use the existing database tables and relationships.
8. Implement actual functionality, not decorative buttons or fake data.
9. Respect role permissions and protect student/parent data.
10. Provide complete copy-paste-ready code directly in chat.

## Delivery format
For each task, provide:
- Task and scope
- Exact file paths
- New or replacement status for each file
- Complete contents of every changed file
- Dependencies and database tables used
- Local testing instructions
- Known limitations

Never claim that code has been tested unless it has actually been executed.

## Shared progress checklist
[Update this checklist after every task.]
- [ ] Figma screen inventory completed
- [ ] Existing screens mapped to files
- [ ] Missing screens mapped to requirements
- [ ] Authentication tested
- [ ] All five role dashboards tested
- [ ] Existing attendance workflows tested
- [ ] Academic features completed and tested
- [ ] Remaining required modules reviewed
- [ ] Final integration and regression testing completed