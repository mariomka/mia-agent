# MCP Server

- `App\Mcp\Servers\MiaServer` at `POST /mcp` exposes the admin panel to MCP clients such as Claude. Clients connect with OAuth 2.1 through Passport: dynamic client registration, PKCE S256 only, and redirect URIs limited to `config/mcp.php`.
- Every capability of the admin panel must also exist as an MCP tool. When you add or change an admin action, add or change its tool in `app/Mcp/Tools` and register it in `MiaServer::$tools`.
- Tools validate their own arguments with the same limits as the admin form (`App\Interviews\InterviewRules`), shape output with `App\Mcp\Presenters`, and declare `#[IsReadOnly]` or `#[IsDestructive]` plus `#[IsOpenWorld(false)]`.
- Test tools with `MiaServer::actingAs($user)->tool(ToolClass::class, $arguments)`.
