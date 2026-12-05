# The decision of scripts/shared-file-hook.sh, which runs this with jq -c -f (jq 1.6 or later) on the hook's JSON and
# the variables $rel (the edited file, relative to its checkout), $lists (the text of every docs/agents/shared-files/*.md)
# and $current (the file's text as it stands, empty for a new file). Prints a PreToolUse "ask" decision or nothing. In
# its own file, not a quoted string in the script, so no character in it can end a shell quote.
def lines: split("\n") | map(rtrimstr("\r"));
def listed_files: [$lists | lines[] | (capture("^- `(?<p>[^`]+)`$") | .p)?];
def listed_sections: [$lists | lines[] | (capture("^- `(?<f>[^`]+)` section `(?<h>.+)`$") | select(.f == $rel) | .h)?];
def level: (capture("^ {0,3}(?<h>#{1,6})(\\s|$)") | .h | length)? // 0;
# For each line, whether it is part of a fenced code block, fences included, as CommonMark has them outside nested containers
def fenced:
  reduce .[] as $l ({fence: null, out: []};
    ([$l | capture("^ {0,3}(?<f>`{3,}|~{3,})(?<rest>.*)$")?] | first) as $m
    | if .fence == null then
        if $m != null and (($m.f[0:1] == "`" and ($m.rest | contains("`"))) | not)
        then .fence = $m.f | .out += [true] else .out += [false] end
      else .out += [true]
        | if $m != null and $m.f[0:1] == .fence[0:1] and ($m.f | length) >= (.fence | length) and ($m.rest | test("^\\s*$"))
          then .fence = null else . end
      end) | .out;
def section($text; $h):
  ($text | lines) as $ls | ($ls | fenced) as $fs
  | ([range(0; $ls | length) | select(($fs[.] | not) and $ls[.] == $h)] | first) as $s
  | if $s == null then null else
      ([range($s + 1; $ls | length) | select(($fs[.] | not) and ($ls[.] | level) > 0 and ($ls[.] | level) <= ($h | level))]
       | first // ($ls | length)) as $e
      | $ls[$s:$e] | join("\n")
    end;
# The text after the edit, or null when its old text is not in the file as it stands
def edit($text; $e):
  if $text == null then null
  elif ($e.old_string // "") == "" then ($e.new_string // "")
  elif ($text | contains($e.old_string)) | not then null
  else $text | split($e.old_string) | join($e.new_string // "") end;
def after($text):
  if .tool_name == "Write" then (.tool_input.content // "")
  elif .tool_name == "MultiEdit" then reduce (.tool_input.edits // [])[] as $e ($text; edit(.; $e))
  else edit($text; .tool_input) end;
def ask($why):
  {hookSpecificOutput: {hookEventName: "PreToolUse", permissionDecision: "ask", permissionDecisionReason:
    ($why + " is copied into this project from the private repository of shared local-development files "
     + "(## Shared files in AGENTS.md, docs/agents/shared-files/): the next copy overwrites a change made here, or "
     + "stops on it. Change it in that repository instead, or tell the user what should change there; approve only "
     + "an edit that belongs in this project, such as its own permission rule in .claude/settings.json.")}};
if (listed_files | index([$rel])) != null then ask($rel)
else
  (after($current)) as $new
  | [listed_sections[] | select(section($current; .) as $before
      | if $new == null then $before != null else $before != section($new; .) end)] as $changed
  | if ($changed | length) > 0 then ask("The " + ($changed | join(", ")) + " section of " + $rel) else empty end
end
