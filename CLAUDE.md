# CLAUDE.md

規約は `AGENTS.md` を正とする。次の行で読み込む。

@AGENTS.md

このファイルには Claude Code 固有の事項だけを書く。共通の規約は `AGENTS.md` に追記し、ここに写さない。

## Claude Code 固有の事項

- サブエージェントに委譲するときは、`AGENTS.md`、対象の issue、完了条件、やらないことを渡す。サブエージェントは会話の内容を知らない。
- サブエージェントの成果は、差分を確認してから完了とする。
- `.claude/settings.local.json` と `.claude/worktrees/` はコミットしない。
