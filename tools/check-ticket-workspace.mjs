import fs from "node:fs";
import vm from "node:vm";
import assert from "node:assert/strict";
class Element {
  constructor(tag) {
    this.tag = tag;
    this.children = [];
    this.dataset = {};
    this.classList = { add() {}, remove() {} };
  }
  append(...children) {
    this.children.push(...children);
  }
  prepend(...children) {
    this.children.unshift(...children);
  }
  replaceChildren(...children) {
    this.children = children;
  }
  setAttribute() {}
  addEventListener() {}
}
const window = { OuinpoTicketing: {} };
vm.runInNewContext(
  fs.readFileSync(
    new URL("../assets/js/front/ticket-simulator.js", import.meta.url),
    "utf8",
  ),
  {
    window,
    document: {
      querySelectorAll: () => [],
      createElement: (tag) => new Element(tag),
    },
  },
);
const flatten = (n) => [n, ...n.children.flatMap(flatten)];
for (const read_only of [false, true]) {
  const root = new Element("div");
  new window.OuinpoTicketUI.Desk(
    root,
    {
      id: 1,
      student_id: 11,
      events: [],
      read_only,
      tickets: [
        {
          id: "T",
          title: "Ticket",
          status: "diagnosing",
          fields: {},
          done: [],
          resources: [],
          tests: {},
          actions: [
            { id: "test", type: "test", label: "Tester la correction" },
            {
              id: "ask",
              type: "specialist",
              label: "Consulter le spécialiste",
            },
          ],
          ai_recipients: [{ id: "requester", label: "Demandeur" }],
        },
      ],
    },
    () => {},
  );
  const nodes = flatten(root);
  for (const text of [
    "Traiter le ticket",
    "Conversation",
    "Tester la correction",
    "Consulter le spécialiste",
  ])
    assert(
      nodes.some((n) => n.textContent === text),
      text,
    );
  assert(!nodes.some((n) => n.tag === "nav"), "No panel navigation required");
  for (const text of ["Ressources", "Notes", "Historique"])
    assert(
      nodes.some((n) => n.tag === "button" && n.textContent === text),
      text,
    );
}
console.log(
  "Unified workspace renders actions, tests, conversation and expandable supports in editable and read-only modes.",
);

const event = (id, event_type, text, ticket_key = "T") => ({id, event_type, ticket_key, created_at:"2026-09-23 10:00:00", payload:{text}});
function renderConversation(events, conversation_after = 0) {
  const root = new Element("div");
  new window.OuinpoTicketUI.Desk(root, {
    id:1,student_id:11,events,read_only:true,
    tickets:[{id:"T",title:"Ticket",status:"new",fields:{},done:[],resources:[],tests:{},actions:[],conversation_after}],
  }, () => {});
  const panelText = name => {
    const panel = flatten(root).find(n => n.tag === "section" && n.children.some(c => c.tag === "h4" && c.textContent === name));
    return flatten(panel).map(n=>n.textContent || "").join("\n");
  };
  return {conversation:panelText("Conversation"),history:panelText("Historique")};
}
const journal=[event(1,"user_message","OLDER_REQUEST"),event(2,"ticket_reset","FIRST_RESET"),event(3,"specialist_reply","OLD_SPECIALIST"),event(4,"ai_reply","OLD_AI"),event(5,"ticket_reset","LAST_RESET"),event(6,"ai_question","NEW_QUESTION"),event(7,"ai_reply","NEW_REPLY"),event(8,"ticket_reset","OTHER_RESET","OTHER")];
let rendered=renderConversation(journal);
assert.doesNotMatch(rendered.conversation,/OLDER_REQUEST|OLD_SPECIALIST|OLD_AI|RESET/);
assert.match(rendered.conversation,/NEW_QUESTION/);
assert.match(rendered.conversation,/NEW_REPLY/);
assert.match(rendered.history,/OLDER_REQUEST/);
assert.match(rendered.history,/OLD_AI/);
assert.match(rendered.history,/LAST_RESET/);
rendered=renderConversation(journal.slice(0,5));
assert.match(rendered.conversation,/Aucun échange depuis la remise à zéro/);
assert.doesNotMatch(rendered.conversation,/OLD_AI/);
// The latest reset is on a later server page: old first-page replies must not reappear after reload.
rendered=renderConversation([event(1,"ai_reply","OLD_FIRST_PAGE")],700);
assert.doesNotMatch(rendered.conversation,/OLD_FIRST_PAGE/);
assert.match(rendered.history,/OLD_FIRST_PAGE/);
rendered=renderConversation([event(1,"ai_reply","OLD_FIRST_PAGE"),event(701,"ai_reply","CURRENT_PAGE")],700);
assert.match(rendered.conversation,/CURRENT_PAGE/);
assert.doesNotMatch(rendered.conversation,/OLD_FIRST_PAGE/);
rendered=renderConversation([event(1,"user_reply","UNRESET_REPLY"),event(2,"ticket_reset","OTHER_RESET","OTHER")]);
assert.match(rendered.conversation,/UNRESET_REPLY/);
console.log("Conversation reset: latest ticket boundary, empty state, retained history, pagination/reload and other-ticket isolation passed.");
