"""Figure: high-level ERD. Principal entities on a 5-column grid; relations use explicit orthogonal routes."""
from common import *
CW, BW, BH, PY, X0 = 85, 62, 27, 64, 3
N = {'universities':(0,0),'colleges':(1,0),'departments':(2,0),'programs':(3,0),'admin_assignments':(4,0),
'school_years':(0,1),'organization_ officer_rosters':(1,1),'organizations':(2,1),'users':(3,1),'evaluations':(4,1),
'proposal_process_ template_versions':(0,2),'organization_ officers':(1,2),'events':(2,2),'venues':(3,2),'evaluation_ form_versions':(4,2),
'proposal_ workflow_runs':(0,3),'canonical_ ppa_packets':(1,3),'event_ participation_scopes':(2,3),'event_days':(3,3),'event_day_ sessions':(4,3),
'proposal_ workflow_tasks':(0,4),'event_permit_ versions':(1,4),'participant_ permit_versions':(1,5),'event_scanner_ assignments':(2,4),'attendance_ records':(4,4),
'proposal_ revision_cycles':(0,5),'scanner_ sessions':(2,5),'raw_scans':(3,5),'pending_ student_links':(4,5)}
s = Svg()
def X(c, f=.5): return X0 + c*CW + BW*f
def Y(r, f=.5): return 6 + r*PY + BH*f
def end(p, q, kind):
    dx, dy = (q[0]>p[0])-(q[0]<p[0]), (q[1]>p[1])-(q[1]<p[1])
    at = lambda k, o=0: (p[0]+dx*k+dy*o, p[1]+dy*k+dx*o)
    if kind[-1] == 'M': s.line([at(0,-3), at(5.5), at(0,3)])
    else: s.line([at(3.5,-3), at(3.5,3)])
    if kind[0] == 'o': s.circle(*at(7.5), 1.9)
    else: s.line([at(6,-3), at(6,3)])
def rel(pts, a='11', b='oM'):
    s.line(pts); end(pts[0], pts[1], a); end(pts[-1], pts[-2], b)
def h(c, r, a='11', b='oM', f=.5): rel([(X(c,1), Y(r,f)), (X(c+1,0), Y(r,f))], a, b)
def hl(c, r, a='11', b='oM', f=.5): rel([(X(c,0), Y(r,f)), (X(c-1,1), Y(r,f))], a, b)
def v(c, r, a='11', b='oM', f=.5): rel([(X(c,f), Y(r,1)), (X(c,f), Y(r+1,0))], a, b)
def gutter(c1, r, c2, g, f1, f2, a='11', b='oM'):
    y = Y(r,1)+g; rel([(X(c1,f1), Y(r,1)), (X(c1,f1), y), (X(c2,f2), y), (X(c2,f2), Y(r+1,0))], a, b)
h(0,0); h(1,0); h(2,0); v(2,0,'o1'); h(0,1); hl(2,1); h(2,1,'o1'); h(3,1); v(1,1); v(2,1); hl(3,2,'o1'); v(2,2); h(3,3)
rel([(X(3,.7),Y(1,0)),(X(3,.7),Y(0,1)+18),(X(4),Y(0,1)+18),(X(4),Y(0,1))])
rel([(X(2,.75),Y(2,0)),(X(2,.75),Y(1,1)+14),(X(4,.3),Y(1,1)+14),(X(4,.3),Y(2,0))])
rel([(X(4,.7),Y(2,0)),(X(4,.7),Y(1,1))],'o1')
gutter(2,2,3,18,.8,.5); gutter(2,2,1,18,.2,.5)
rel([(X(2,.0),Y(2,.75)),(X(1,1)+8,Y(2,.75)),(X(1,1)+8,Y(2,1)+10),(X(0,.8),Y(2,1)+10),(X(0,.8),Y(3,0))])
v(0,2,f=.35); v(0,3,f=.35); gutter(0,3,1,18,.8,.5,'o1'); v(0,4,f=.5); v(1,4); hl(2,3,'o1','o1')
v(2,3,'o1'); v(2,4,'o1'); h(2,5,'o1'); h(3,5,'o1'); v(4,3,'o1',f=.6); gutter(2,3,4,20,.8,.25,'o1')
rel([(X(3,.4),Y(1,1)),(X(3,.4),Y(1,1)+22),(X(4,1)+10,Y(1,1)+22),(X(4,1)+10,Y(4,.5)),(X(4,1),Y(4,.5))])
rel([(X(2,.2),Y(3,1)),(X(2,.2),Y(3,1)+12),(X(0,1)+7,Y(3,1)+12),(X(0,1)+7,Y(3,.7)),(X(0,1),Y(3,.7))],'o1','o1')
rel([(X(2,0),Y(3,.8)),(X(2,0)-6,Y(3,.8)),(X(2,0)-6,Y(5)),(X(1,1),Y(5))])
for n,(c,r) in N.items():
    core = n in ('events','users','organizations','proposal_ workflow_runs')
    s.rect(X(c,0), Y(r,0), BW, BH, '#e3e3e3' if core else '#fff', 1)
    L = n.split(' '); fs = min([7.4]+[7.4*(BW-4)/tw(l,7.4,core) for l in L]); s.mtext(X(c), Y(r), L, fs, core)
s.save('erd-01-overview', 417, Y(5,1)+5)
