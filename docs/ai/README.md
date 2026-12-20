# AI Maintenance Notes

Use this folder for machine-readable or agent-oriented package guidance that supplements the human API and threat model. The top-level `docs/AI.md` is the canonical short context.

Agent changes must preserve explicit registration, instance isolation, PSR-14 identity and exception semantics, and the optional Core boundary. Do not infer authorization or tenant trust from event dispatch. Tests and executable examples are the evidence for behavior; documentation must not describe a contract that code does not implement.
