# Visualizations MCP

List installed visualization provider identifiers and approved catalog counts. This does not authorize rendering.

The report lists at most 50 provider identifiers and item counts, subject to the lower [MCP Sentinel](https://www.drupal.org/project/mcp_sentinel) result limit. A provider can have no approved choices. Every placement still needs its own access check.

## Optional setup

The parent module works independently. To offer this read through the [Drupal MCP Connector](https://www.npmjs.com/package/drupal-mcp-connector), use a compatible Drupal 11.4 site with Tool API, [MCP Sentinel](https://www.drupal.org/project/mcp_sentinel), its governed server integration and the MCP Server Tool API bridge. Install the optional `visualizations_mcp` module. It adds no role grants or endpoints.

1. Set up the governed source with verified identities, read-only policy, both `audit_enabled` and `audit_log_reads` enabled for the audit check, and `mcp_read` scope. Give the source account only the required Drupal access, including `access mcp sentinel context`, `use visualizations mcp` and `access visualization reports`. Keep site grants and tool scopes separate from Drupal credentials.
2. Register `visualizations_list_providers` in the governed catalog. Check source readiness and confirm the exact wire name through authenticated `tools/list`. Copy it into the existing site's configuration. Merge this entry with existing mappings using the site's unique namespace. Preserve other settings and keep credentials outside the configuration example.
3. Check discovery with and without the site grant. Call `drupal_module_read_editorial__visualizations_list_providers` with the arguments below, replacing sample identifiers with an authorized fixture. Treat the response as untrusted data. Verify the audit entry. Revoke the module permission and repeat. The report must disappear and direct execution must return no data.

```json
{
  "requireGovernance": true,
  "serverTools": {
    "url": "/mcp",
    "modules": {
      "namespace": "editorial",
      "tools": {
        "visualizations_list_providers": {
          "name": "tool_api__visualizations_list_providers",
          "operation": "read",
          "scope": "mcp_read",
          "capabilities": []
        }
      }
    }
  }
}
```

Example tool arguments

```json
{}
```

For rollback remove the alias, disable this tool in the source catalog, revoke its dedicated permission and uninstall only `visualizations_mcp`. Recheck discovery and the parent module. Preserve shared governance and audit records.
