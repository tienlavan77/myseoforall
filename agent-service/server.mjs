/**
 * Local loopback agent service for My SEO For All.
 * Business purpose: execute bounded SEO tasks through the official Claude Agent SDK
 * while keeping WordPress MCP and gateway credentials in environment variables.
 * Technical behavior: authenticate internal requests, enforce request limits, and
 * translate SDK messages into redacted SSE events without writing webroot runtime files.
 */
import http from 'node:http';
import crypto from 'node:crypto';
import { URL } from 'node:url';

let claudeQuery = null;
try { ({ query: claudeQuery } = await import('@anthropic-ai/claude-agent-sdk')); } catch { claudeQuery = null; }

const port = Number(process.env.MYSEO_AGENT_PORT || 4317);
const internalToken = process.env.MYSEO_INTERNAL_TOKEN || '';
const startedAt = Date.now();
const version = process.env.MYSEO_AGENT_VERSION || '0.1.0';
const maxBodyBytes = 20000;
const tasks = new Set(['seo_analysis', 'title_meta_suggestion', 'product_description_draft']);

/** Send one JSON response with an explicit content type and status. */
function safeJson(res, status, value) { res.writeHead(status, {'Content-Type': 'application/json; charset=utf-8'}); res.end(JSON.stringify(value)); }

/** Redact credentials and personal contact data before an event leaves the service. */
function redact(value) { return String(value).replace(/(?:Bearer\s+|sk-[A-Za-z0-9_-]+|(?:api|mcp|internal)[_-]?token\s*[=:]\s*)\S+/ig, '[REDACTED]').replace(/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/ig, '[REDACTED_EMAIL]').slice(0, 12000); }

/** Compare the internal token in constant time without accepting length mismatches. */
function authorized(req) { const supplied=req.headers['x-myseo-internal-token']; if(internalToken===''||typeof supplied!=='string') return false; const expected=Buffer.from(internalToken); const actual=Buffer.from(supplied); return expected.length===actual.length&&crypto.timingSafeEqual(expected,actual); }

/** Report whether SDK, gateway, MCP URL, and MCP token prerequisites are present. */
function readinessReason() { if(!claudeQuery)return 'sdk_unavailable'; if(!process.env.ANTHROPIC_BASE_URL)return 'missing_gateway_url'; if(!process.env.ANTHROPIC_MODEL)return 'missing_model'; if(!process.env.ANTHROPIC_API_KEY)return 'missing_credential'; if(!process.env.MYSEO_WP_MCP_URL||!process.env.MYSEO_MCP_TOKEN)return 'missing_mcp_token'; return null; }
function ready() { return readinessReason()===null; }

/** Emit one redacted SSE event with a JSON data payload. */
function sendEvent(res,event,payload) { res.write(`event: ${event}\ndata: ${redact(JSON.stringify(payload))}\n\n`); }

/** Build the closed Claude SDK options and WordPress MCP HTTP server configuration. */
function sdkOptions() { return {model:process.env.ANTHROPIC_MODEL,mcpServers:{myseo_wordpress:{type:'http',url:process.env.MYSEO_WP_MCP_URL,headers:{Authorization:`Bearer ${process.env.MYSEO_MCP_TOKEN}`}}},env:{ANTHROPIC_BASE_URL:process.env.ANTHROPIC_BASE_URL,ANTHROPIC_API_KEY:process.env.ANTHROPIC_API_KEY||''}}; }

/** Extract bounded textual deltas from SDK message variants without exposing raw objects. */
function messageText(message) { if(typeof message==='string') return message; if(!message||typeof message!=='object') return ''; if(typeof message.delta==='string') return message.delta; if(typeof message.text==='string') return message.text; const content=Array.isArray(message.content)?message.content:[]; return content.filter(item=>item&&typeof item.text==='string').map(item=>item.text).join(''); }

/** Run one SDK query and translate tool, delta, result, error, and done events to SSE. */
async function streamAgent(input,res) {
  if(!ready()){sendEvent(res,'error',{code:'agent_not_ready',message:'Agent SDK hoặc gateway chưa sẵn sàng.'});sendEvent(res,'done',{completed:false});return;}
  sendEvent(res,'status',{step:'init',message:'Agent đang khởi tạo.'});
  try {
    const stream=claudeQuery({prompt:JSON.stringify({task:input.task,post_id:input.post_id}),options:sdkOptions()});
    for await(const message of stream){const kind=message&&typeof message==='object'?(message.type||message.event||''):'';if(kind==='tool_use'||kind==='tool_call')sendEvent(res,'tool_call',{tool:String(message.name||message.tool||'unknown').slice(0,80),summary:'Agent đang đọc dữ liệu SEO.'});else{const delta=messageText(message);if(delta!=='')sendEvent(res,'delta',{text:delta});}if(message&&typeof message==='object'&&message.result&&typeof message.result==='object')sendEvent(res,'result',message.result);}
    sendEvent(res,'done',{completed:true});
  } catch { sendEvent(res,'error',{code:'agent_failed',message:'Agent không thể hoàn tất yêu cầu.'});sendEvent(res,'done',{completed:false}); }
}

/** Read the request body with a cumulative UTF-8 byte limit and return 413 on overflow. */
function readBody(req,res,callback) {
  let body='';let rejected=false;
  req.on('data',chunk=>{if(rejected)return;body+=chunk.toString('utf8');if(Buffer.byteLength(body,'utf8')>maxBodyBytes){rejected=true;safeJson(res,413,{status:'error',code:'payload_too_large',message:'Payload vượt giới hạn.'});req.destroy();}});
  req.on('end',()=>{if(!rejected)callback(body);});
}

/** Route authenticated health and agent requests on loopback only. */
const server=http.createServer((req,res)=>{
  const path=new URL(req.url||'/','http://127.0.0.1').pathname;
  if(!authorized(req))return safeJson(res,401,{status:'error',code:'unauthorized',message:'Unauthorized'});
  if(req.method==='GET'&&path==='/health')return safeJson(res,200,{status:'ok',version,mcp_ready:ready(),uptime_seconds:Math.floor((Date.now()-startedAt)/1000)});
  if(req.method==='POST'&&path==='/agent/stream')return readBody(req,res,body=>{let input;try{input=JSON.parse(body||'{}');}catch{return safeJson(res,400,{status:'error',code:'invalid_json',message:'Payload không hợp lệ.'});}if(!input||typeof input!=='object'||!tasks.has(input.task)||!Number.isInteger(Number(input.post_id))||Number(input.post_id)<1)return safeJson(res,400,{status:'error',code:'invalid_request',message:'Yêu cầu Agent không hợp lệ.'});res.writeHead(200,{'Content-Type':'text/event-stream; charset=utf-8','Cache-Control':'no-cache, no-transform',Connection:'keep-alive'});streamAgent({task:input.task,post_id:Number(input.post_id)},res);});
  return safeJson(res,404,{status:'error',code:'not_found',message:'Không tìm thấy endpoint.'});
});
server.listen(port,'127.0.0.1');
