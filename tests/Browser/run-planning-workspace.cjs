require("./run-workspace.cjs").run({
    name: "planning",
    dirVariable: "OFFICE_PLANNING_UI_DIR",
    originVariable: "OFFICE_PLANNING_UI_ORIGIN",
    suite: "tests/Feature/Modules/Planning",
    checker: "check-planning-workspace.cjs",
});
