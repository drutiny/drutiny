# Reports

`profile:run`, `policy:audit` and `audit:run` render their results through a
**format** and write the result with a **store**.

## Formats

Use `--format` (`-f`) to choose a format. Repeat it to render more than one:

```bash
drutiny profile:run <profile> <target> -f html -f json
```

Format | Extension | Description
------ | --------- | -----------
`terminal` | `md` | The default. Markdown styled for the terminal.
`markdown` | `md` | A Markdown report.
`html` | `html` | A self-contained HTML report with a table of contents and charts.
`json` | `json` | The full results, including every token each audit gathered. Use this to keep results or to render other formats later.
`junit` | `xml` | JUnit XML, for CI test reporting. Needs the [JUnit package](Packages.md#junit).
`codeclimate` | `json` | The [Code Climate engine](https://github.com/codeclimate/platform/blob/master/spec/analyzers/SPEC.md) format, used by GitLab's Code Quality widget. Provided by the [Code Climate package](Packages.md#code-climate).

Profiles can change how the `terminal`, `markdown` and `html` formats look.
See [Writing profiles](../Develop/Profile/GettingStarted.md#format).

## Stores

A store decides where a rendered report goes.

Store | Writes to
----- | ---------
`terminal` | Standard output.
`fs` | A file in the report directory.

If you don't set `--store` (`-s`), Drutiny chooses one from the **first**
format: `fs` for `html` and `json`, otherwise `terminal`. The same store is
used for every format in the command.

```bash
# Writes both files, because the first format is html.
drutiny profile:run <profile> <target> -f html -f json

# Writes a Markdown file instead of printing it.
drutiny profile:run <profile> <target> -f markdown -s fs

# Prints JSON to stdout, for piping into another tool.
drutiny profile:run <profile> <target> -f json -s terminal
```

## Report directory and file names

File-based reports are written to `--report-dir` (`-o`). The default is the
`DRUTINY_REPORT_DIR` environment variable, or else the current directory.
Drutiny creates the directory if it doesn't exist.

```bash
export DRUTINY_REPORT_DIR=$HOME/Reports
drutiny profile:run <profile> <target> -f html
```

Files are named `<target>-<profile>-<uri>-<start>.<language>.<extension>`,
for example:

```text
nonenone-test-httpexample.com-20260101-000000.en.html
```

## Render a saved report

A JSON report contains everything needed to render the report again in
another format, without auditing the target again:

```bash
drutiny profile:run <profile> <target> -f json -o reports
drutiny report:render reports/<file>.json -f html -o reports
```

!!! warning "Known issue"
    `report:render` currently fails on JSON reports from `profile:run` with a
    `PolicyDefinition` type error.
